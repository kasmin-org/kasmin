<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * The message of a night to the maintainers. One issue stays open while something needs a person; it is written anew every night and
 * commented only when its content changes. A release gets an issue of its own that is closed at once – the assignment sends the notification.
 *
 * @phpstan-type Result array<array-key, mixed>
 */
final class Report
{
    /** States of a cycle that need a person. The others: none, waiting, ready, merged. */
    private const array ATTENTION = ['failed', 'suspicious', 'unreviewed', 'withheld', 'blocked', 'unpublished'];

    /**
     * @param  list<Result>  $results  result.json of the cycles
     * @param  array<string, string>  $jobs  name of a job => its result in GitHub Actions
     * @param  list<string>  $explained  the failed jobs whose scripts said why
     * @return array{summary: string, attention: string, released: string, halt: string} Markdown; '' = nothing to say. halt: a failure without a reason, or something like a key in an answer of Claude: nothing is published until a person has looked
     */
    public static function compose(array $results, array $jobs, array $explained, bool $publish, string $run): array
    {
        $summary = $attention = $released = $left = $halt = '';
        $trial = $publish ? '' : ' (trial run: nothing is published)';
        foreach ($results as $result) {
            $target = Json::first(PullRequests::plain(Json::string($result, 'target')), '?');
            $state = Json::first(Json::string($result, 'state'), 'failed');
            $text = "### {$target}: ".self::state($state).$trial."\n\n".self::details($result, $publish);
            $summary .= $text."\n";
            $notices = array_map(self::line(...), Json::strings($result, 'notices'));
            if (in_array($state, self::ATTENTION, true)) {
                $attention .= $text."\n";
            } elseif ($notices !== []) {
                $attention .= "### {$target}\n\n- ".implode("\n- ", $notices)."\n\n";
            }
            if ($state === 'merged' && $target === 'main') {
                $version = PullRequests::plain(Json::string($result, 'version'));
                $released = "Kasmin {$version} is released: ".strstr($run, '/actions/', true)."/releases/tag/v{$version}\n\n".self::details($result);
            }
            if ($state === 'withheld') {
                $halt .= "### {$target}: something like an access key in an answer of Claude\n\n".self::details($result)."\n";
            }
            foreach (Json::rows($result, 'left') as $pull) {
                $number = (int) Json::string($pull, 'number');
                $left .= '- '.($number > 0 ? "#{$number} " : '').trim(PullRequests::plain(Json::string($pull, 'title')).': '.PullRequests::plain(Json::string($pull, 'reason')), ': ')."\n";
            }
        }
        if ($left !== '') {
            $left = "### Pull requests left for a maintainer\n\n{$left}\n";
            $summary .= $left;
            $attention .= $left;
        }
        $broken = array_values(array_diff(array_keys(array_filter($jobs, fn (string $result): bool => in_array($result, ['failure', 'cancelled'], true))), $explained));
        if ($broken !== []) {
            $text = "### A failure without a reason\n\nJobs: ".implode(', ', $broken).". None of our scripts says why.\n\nThis needs a person and must not simply be tried again: a step that fails without a word, for example the clean-up after a job, "
                .'can be the trace of an attack (actions changed on the computer of the job, a poisoned cache, a forged artifact). Read the log of the job to its last line. '
                ."What to check: docs/development/dependency-automation.md, \"When a key may have leaked\".\n";
            $summary .= $text;
            $halt .= $text;
        }
        if ($attention !== '') {
            // Compared without the numbers that change every night: the same trouble gives no second message.
            $attention .= self::judged($results)."\n<!-- content ".substr(hash('sha256', (string) preg_replace('/#\d+ \(automation\)|[0-9a-f]{40}|CI \d+/', '', $attention)), 0, 16)." -->\nRun: {$run}\n";
        }

        return ['summary' => Json::first($summary, "Nothing to update.\n"), 'attention' => $attention, 'released' => $released === '' ? '' : $released."\nRun: {$run}\n", 'halt' => $halt === '' ? '' : "{$halt}\nUntil this issue is closed the automation only tries and publishes nothing.\n\nRun: {$run}\n"];
    }

    /**
     * Updates a session has stopped: the same one is not read again every night (review.sh). An update nobody has judged is.
     *
     * @param  list<Result>  $results
     */
    private static function judged(array $results): string
    {
        $seen = array_filter(array_map(fn (array $r): string => Json::string($r, 'state') === 'suspicious' ? Json::string($r, 'seen') : '', $results), fn (string $s): bool => preg_match('/^[0-9a-f]{64}$/D', $s) === 1);

        return implode('', array_map(fn (string $s): string => "\n<!-- judged {$s} -->", $seen));
    }

    /** The mark of the content, to compare two messages. */
    public static function mark(string $text): string
    {
        preg_match_all('/<!-- content ([0-9a-f]{16}) -->/', $text, $match);

        return $match[1] === [] ? '' : $match[1][count($match[1]) - 1];
    }

    /** @param Result $result */
    public static function details(array $result, bool $publish = true): string
    {
        $text = '';
        $pull = (int) Json::string($result, 'pull');
        if ($pull > 0) {
            $text .= "Pull request: #{$pull} (automation)\n\n";
        }
        $lines = array_map(fn (string $r): string => '- '.self::line($r), [...Json::strings($result, 'reasons'), ...Json::strings($result, 'notices')]);
        $text .= $lines === [] ? '' : implode("\n", array_slice($lines, 0, 30))."\n\n";
        foreach (['closed' => 'Advisories closed', 'remaining' => 'Advisories still open'] as $key => $title) {
            $items = array_map(fn (array $a): string => '- '.PullRequests::plain(Json::string($a, 'package')).' '.PullRequests::plain(Json::string($a, 'id')).' ('.PullRequests::plain(Json::string($a, 'severity')).')', Json::rows($result, $key));
            $text .= $items === [] ? '' : "{$title}:\n\n".implode("\n", array_unique($items))."\n\n";
        }
        $version = PullRequests::plain(Json::string($result, 'version'));
        if ($publish && $pull > 0 && $version !== '' && in_array(Json::string($result, 'state'), ['suspicious', 'unreviewed'], true)) {
            $text .= "To release it yourself: read the changes, merge the pull request and set the tag v{$version} on the merge commit. Without the tag nothing is published, and the automation waits.\n\n";
        }
        $updates = array_map(
            fn (array $c): string => '- '.PullRequests::plain(Json::string($c, 'name')).' '.PullRequests::plain(Json::string($c, 'from')).' → '.PullRequests::plain(Json::string($c, 'to')),
            array_filter(Json::rows($result, 'updates'), fn (array $c): bool => ! Json::isTrue($c, 'platform')),
        );
        $text .= $updates === [] ? '' : '<details><summary>'.count($updates)." packages</summary>\n\n".implode("\n", $updates)."\n\n</details>\n\n";
        $unread = array_map(fn (string $o): string => '- '.self::line($o), Json::strings($result, 'unread'));

        return $text.($unread === [] ? '' : '<details><summary>'.count($unread)." parts of tools for checks and tests were not read</summary>\n\n".implode("\n", array_slice($unread, 0, 40))."\n\n</details>\n\n");
    }

    private static function state(string $state): string
    {
        return [
            'none' => 'nothing to update',
            'waiting' => 'waits for a version that is old enough',
            'ready' => 'ready',
            'merged' => 'published',
            'suspicious' => 'stopped, something in the packages needs an explanation',
            'unreviewed' => 'stopped, somebody has to read the packages',
            'withheld' => 'stopped, something like an access key was in an answer of Claude',
            'blocked' => 'stopped, needs a decision',
            'unpublished' => 'the last release is not finished',
        ][$state] ?? 'stopped, it could not be finished';
    }

    /** One line of a list, without mentions and HTML. */
    private static function line(string $text): string
    {
        $text = (string) preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($text));

        return Guard::secrets($text) ? 'withheld: it contains something that looks like an access key' : PullRequests::defused(str_replace(['@', '<', '>', '`', '['], ['(at)', '(', ')', "'", '('], mb_substr($text, 0, 700)));
    }
}
