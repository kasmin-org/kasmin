<?php

namespace App\Support\Mail\Twig;

use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\CoreExtension;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Sandbox\SecurityPolicy;
use Twig\TwigFilter;

/**
 * The sandboxed Twig of the mail templates and of the texts of the document templates (review of package 20, question 189).
 * The sandbox decides what a template may name (tags, filters, no functions, no objects); it does not limit what a template
 * may cost. Ranges ("1..100000000") are a function for the sandbox and refused, but "{% set s = s ~ s %}" thirty times, a
 * capture or a join that copies a text into itself, or loops inside loops fill the memory or run for minutes – the PHP
 * process ends with a fatal error, for a template that only needs to be saved once (on a condition the sample data does not
 * meet, it would stop every mail or invoice made with it).
 *
 * So every value a template makes (a "~", a filter, a printed value) is checked while it renders: at most MAX_STRING bytes
 * per value, at most MAX_MEMORY more memory than at the start, at most MAX_ITERATIONS passes of all its loops together. The
 * spread operator ("[...a, ...a]") is refused when it is compiled: it doubles a list in one step. A template over a limit
 * stops with a RuntimeError, which the renderers report as a problem of the template.
 */
final class TwigLimits extends AbstractExtension
{
    /** Bytes of one value (a text, a joined list): far more than any mail or text of a document needs. */
    public const int MAX_STRING = 1_048_576;

    /** Bytes of memory a render may use above what was in use when it started. */
    public const int MAX_MEMORY = 16 * 1_048_576;

    /** Passes of all loops of one render together. */
    public const int MAX_ITERATIONS = 10_000;

    public const string TOO_BIG = 'The template makes too much text or uses too much memory.';

    public const string TOO_MANY_LOOPS = 'The loops of the template run too often.';

    public const string SPREAD = 'The spread operator "..." is not allowed in templates.';

    private static ?int $baseline = null;

    private static int $iterations = 0;

    /**
     * A sandboxed environment with these templates, these tags and filters, and the limits.
     *
     * @param  array<string, string>  $templates
     * @param  list<string>  $tags
     * @param  list<string>  $filters
     * @param  bool  $strict  false: what is not there is empty instead of an error
     */
    public static function environment(array $templates, array $tags, array $filters, bool $strict = true): Environment
    {
        $twig = new Environment(new ArrayLoader($templates), ['autoescape' => 'html', 'strict_variables' => $strict, 'cache' => false]);
        $twig->addExtension(new SandboxExtension(new SecurityPolicy($tags, $filters, [], [], []), true));
        $twig->addExtension(new self);

        return $twig;
    }

    /**
     * Renders a template of the environment; the limits count from here.
     *
     * @param  array<string, mixed>  $context
     */
    public static function render(Environment $twig, string $name, array $context): string
    {
        $previous = [self::$baseline, self::$iterations];
        self::$baseline = memory_get_usage();
        self::$iterations = 0;
        try {
            return $twig->render($name, $context);
        } finally {
            [self::$baseline, self::$iterations] = $previous;
        }
    }

    public function getNodeVisitors(): array
    {
        return [new LimitsNodeVisitor];
    }

    public function getFilters(): array
    {
        // Replaces the "join" of Twig (extensions added later win): the length is checked before the text is made.
        return [new TwigFilter('join', self::join(...))];
    }

    /** A value made by the template (compiled around "~", filters and printed values). */
    public static function value(mixed $value): mixed
    {
        if ((is_string($value) || $value instanceof Markup) && strlen((string) $value) > self::MAX_STRING) {
            throw new RuntimeError(self::TOO_BIG);
        }
        self::memory();

        return $value;
    }

    /** One pass of a loop (compiled at the start of the body of every "for"). */
    public static function tick(): void
    {
        if (++self::$iterations > self::MAX_ITERATIONS) {
            throw new RuntimeError(self::TOO_MANY_LOOPS);
        }
        self::memory();
    }

    /** The filter "join" of Twig, with the length of the result checked before it is made. */
    public static function join(mixed $value, mixed $glue = '', mixed $and = null): string
    {
        if (is_iterable($value)) {
            $value = is_array($value) ? $value : iterator_to_array($value, false);
            $length = max(0, count($value) - 1) * strlen(self::text($glue)) + strlen(self::text($and));
            foreach ($value as $item) {
                $length += strlen(self::text($item));
                if ($length > self::MAX_STRING) {
                    throw new RuntimeError(self::TOO_BIG);
                }
            }
        }

        return CoreExtension::join(is_iterable($value) || is_scalar($value) || $value === null ? $value : self::text($value), self::text($glue), $and === null ? null : self::text($and));
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) || $value === null || $value instanceof \Stringable ? (string) $value : 'Array';
    }

    private static function memory(): void
    {
        self::$baseline ??= memory_get_usage();
        if (memory_get_usage() - self::$baseline > self::MAX_MEMORY) {
            throw new RuntimeError(self::TOO_BIG);
        }
    }
}
