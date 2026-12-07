<?php

namespace App\Support\Mail\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Expression\AbstractExpression;

/** An expression whose value goes through TwigLimits::value() (see LimitsNodeVisitor). */
#[YieldReady]
final class CheckedValue extends AbstractExpression
{
    public function __construct(AbstractExpression $expr)
    {
        parent::__construct(['expr' => $expr], [], $expr->getTemplateLine());
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->raw('\\'.TwigLimits::class.'::value(')->subcompile($this->getNode('expr'))->raw(')');
    }
}
