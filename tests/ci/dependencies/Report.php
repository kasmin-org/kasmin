<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * The message of a night to the maintainers. One issue stays open while something needs a person; it is commented only when the
 * content changes. A release gets an issue of its own that is closed at once – the assignment sends the notification.
 *
 * @phpstan-type Result array<array-key, mixed>
 */
final class Report
{
    public const string OPEN_TITLE = 'Dependency updates need a maintainer';

    /** States of a cycle that need a person. The others: none, waiting (a young version), ready, merged. */
    private const array ATTENTION = ['failed', 'suspicious', 'unreviewed', 'blocked'];

    /**
     * @param  list<Result>  $results  result.json of the cycles
     * @param  array<string, string>  $jobs  name of a job => its result in GitHub Actions
     * @return array{summary: string, attention: string, released: string} Markdown; '' = nothing to say
     */
    public static function compose(array $results, array $jobs, bool $publish, string $run): array
    {
        $summary = $attention = '';
        $released = '';
        $trial = $publish ? '' : ' (trial run: nothing is published)';
        foreach ($results as $result) {
            $target = Json::first(PullRequests::plain(Json::string($result, 'target')), '?');
            $state = Json::first(Json::string($result, 'state'), 'failed');
            $text = "### {$target}: ".self::state($state).$trial."\n\n".self::details($result);
            $summary .= $text."\n";
            if (in_array($state, self::ATTENTION, true)) {
                $attention .= $text."\n";
            }
            if ($state === 'merged' && $target === 'main') {
                $version = Json::string($result, 'version');
                $released = "Kasmin {$version} is released: https://github.com/kasmin-org/kasmin/releases/tag/v{$version}\n\n".self::details($result);
            }
        }
        $left = '';
        foreach ($results as $result) {
            foreach (Json::rows($result, 'left') as $pull) {
                $left .= '- #'.(int) Json::string($pull, 'number').' '.PullRequests::plain(Json::string($pull, 'title')).': '.PullRequests::plain(Json::string($pull, 'reason'))."\n";
            }
        }
        if ($left !== '') {
            $left = "### Left for a maintainer\n\n{$left}\n";
            $summary .= $left;
            $attention .= $left;
        }
        $broken = array_keys(array_filter($jobs, fn (string $result): bool => in_array($result, ['failure', 'cancelled'], true)));
        if ($broken !== []) {
            $text = "### The automation itself failed\n\nJobs: ".implode(', ', $broken).".\n";
            $summary .= $text;
            $attention .= $text;
        }
        if ($attention !== '') {
            // Compared without the link to the run and the numbers of the branches: the same trouble gives no second message.
            $attention .= "\n<!-- content ".substr(hash('sha256', (string) preg_replace('/#\d+ \(automation\)|[0-9a-f]{40}/', '', $attention)), 0, 16)." -->\nRun: {$run}\n";
        }

        return ['summary' => Json::first($summary, "Nothing to update.\n"), 'attention' => $attention, 'released' => $released === '' ? '' : $released."\nRun: {$run}\n"];
    }

    /** The mark of the content, to compare two messages. */
    public static function mark(string $text): string
    {
        preg_match_all('/<!-- content ([0-9a-f]{16}) -->/', $text, $match);

        return $match[1] === [] ? '' : $match[1][count($match[1]) - 1];
    }

    private static function state(string $state): string
    {
        return [
            'none' => 'nothing to update',
            'waiting' => 'waits, the version that closes the advisory is younger than three days',
            'ready' => 'ready',
            'merged' => 'published',
            'suspicious' => 'stopped, the review of the package sources found something',
            'unreviewed' => 'stopped, the review of the package sources did not end',
            'blocked' => 'stopped, needs a decision',
        ][$state] ?? 'stopped, the checks stay red';
    }

    /** @param Result $result */
    public static function details(array $result): string
    {
        $text = '';
        $pull = (int) Json::string($result, 'pull');
        if ($pull > 0) {
            $text .= "Pull request: #{$pull} (automation)\n\n";
        }
        $reasons = array_map(fn (string $r): string => '- '.self::line($r), Json::strings($result, 'reasons'));
        $text .= $reasons === [] ? '' : implode("\n", array_slice($reasons, 0, 30))."\n\n";
        foreach (['closed' => 'Advisories closed', 'remaining' => 'Advisories still open'] as $key => $title) {
            $items = array_map(fn (array $a): string => '- '.PullRequests::plain(Json::string($a, 'package')).' '.PullRequests::plain(Json::string($a, 'id')).' ('.PullRequests::plain(Json::string($a, 'severity')).')', Json::rows($result, $key));
            $text .= $items === [] ? '' : "{$title}:\n\n".implode("\n", array_unique($items))."\n\n";
        }
        $updates = array_map(fn (array $c): string => '- '.PullRequests::plain(Json::string($c, 'name')).' '.PullRequests::plain(Json::string($c, 'from')).' → '.PullRequests::plain(Json::string($c, 'to')), array_filter(Json::rows($result, 'updates'), fn (array $c): bool => ($c['platform'] ?? false) !== true));
        $text .= $updates === [] ? '' : '<details><summary>'.count($updates)." packages</summary>\n\n".implode("\n", $updates)."\n\n</details>\n\n";
        $omitted = Json::strings($result, 'omitted');

        return $text.($omitted === [] ? '' : '<details><summary>'.count($omitted)." parts of the packages were not read</summary>\n\n".implode("\n", array_map(fn (string $o): string => '- '.self::line($o), array_slice($omitted, 0, 40)))."\n\n</details>\n\n");
    }

    /** One line of a list, without mentions and HTML. */
    private static function line(string $text): string
    {
        return Guard::secrets($text) ? 'withheld: it contains something that looks like an access key' : str_replace(['@', '<', '>', "\n", '`'], ['(at)', '(', ')', ' ', "'"], mb_substr($text, 0, 700));
    }
}
