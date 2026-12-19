<?php

namespace Tests\Unit\Ci;

use ImageCleanup;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

require_once dirname(__DIR__, 2).'/ci/clean-images.php';

/**
 * The clean-up of the container images (tests/ci/clean-images.php, workflow "Clean up container images") against
 * invented answers of the package API and the registry: what stays, what goes, and that it stops instead of deleting
 * whenever an answer is not what it expects.
 */
class CleanImagesTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    private const string MAIN = 'aaaaaaa111111111111111111111111111111111';

    /** @var list<array{id: int, digest: string, tags: list<string>, created: int}> */
    private array $versions = [];

    /** @var array<string, array<mixed>> digest => manifest */
    private array $manifests = [];

    /** @var list<string> branches with an open pull request of the repository itself */
    private array $pulls = [];

    /** @var list<string> */
    private array $requests = [];

    /** @var list<string> */
    private array $output = [];

    /** @var array<string, array{0: int, 1: string}> address (or a part of it) => answer that replaces the invented one */
    private array $broken = [];

    public function test_tags_say_what_an_image_is(): void
    {
        foreach (['1.2.3', '0.66', '1', 'v1.2.3', 'latest', '1.3.0-rc.1'] as $tag) {
            $this->assertSame('release', ImageCleanup::kind($tag), $tag);
        }
        $this->assertSame('head', ImageCleanup::kind('main'));
        $this->assertSame('head', ImageCleanup::kind('develop'));
        $this->assertSame('commit', ImageCleanup::kind('sha-1c8bdb2'));
        $this->assertSame('attached', ImageCleanup::kind('sha256-'.str_repeat('a', 64)));
        $this->assertSame('attached', ImageCleanup::kind('sha256-'.str_repeat('a', 64).'.sig'));
        foreach (['feature-0.66-lists', 'release-0.4.0', '1-fix', 'latest-fix', 'branch-main', 'sha-nothex'] as $tag) {
            $this->assertSame('branch', ImageCleanup::kind($tag), $tag);
        }
    }

    public function test_the_tag_of_a_branch_is_the_one_the_ci_gives_it(): void
    {
        $this->assertSame('feature-0.66-lists', ImageCleanup::tagOfBranch('feature/0.66-lists'));
        $this->assertSame('branch-latest', ImageCleanup::tagOfBranch('latest'));
        $this->assertSame('branch-Main', ImageCleanup::tagOfBranch('Main'));
        $this->assertSame('branch-0.65', ImageCleanup::tagOfBranch('0.65'));
        $this->assertSame('branch-sha-1c8bdb2', ImageCleanup::tagOfBranch('sha-1c8bdb2'));
        $this->assertSame('1-fix', ImageCleanup::tagOfBranch('1-fix'));
    }

    public function test_the_clean_up_and_the_ci_give_a_branch_the_same_tag(): void
    {
        $workflow = (array) Yaml::parseFile(dirname(__DIR__, 3).'/.github/workflows/ci.yml');
        $jobs = $workflow['jobs'] ?? null;
        $docker = is_array($jobs) ? ($jobs['docker'] ?? null) : null;
        $steps = is_array($docker) ? ($docker['steps'] ?? null) : null;
        $this->assertIsArray($steps);
        $script = '';
        foreach ($steps as $step) {
            if (is_array($step) && ($step['id'] ?? null) === 'publish' && is_string($step['run'] ?? null)) {
                $script = $step['run'];
            }
        }
        $this->assertNotSame('', $script, 'the step "Publish the image?" of the job docker');
        $output = (string) tempnam(sys_get_temp_dir(), 'tag');
        foreach (['feature/0.66-lists', 'fix/über#12', 'latest', 'Develop', 'main', '0.65.0', '1', 'v1.2.0', '1.0.0-rc.1', 'sha-1c8bdb2', 'sha-x', '1-fix', 'release-0.65.0'] as $branch) {
            file_put_contents($output, '');
            $process = new Process(['bash', '-e', '-c', $script], null, ['HEAD_REF' => $branch, 'OWN_PR' => 'true', 'GITHUB_EVENT_NAME' => 'pull_request',
                'GITHUB_OUTPUT' => $output, 'PATH' => (string) getenv('PATH')]);
            $this->assertSame(0, $process->run(), $process->getErrorOutput());
            $this->assertStringContainsString('branch='.ImageCleanup::tagOfBranch($branch)."\n", (string) file_get_contents($output), $branch);
        }
        unlink($output);
    }

    public function test_releases_and_the_newest_of_main_and_develop_always_stay_with_their_parts_and_signatures(): void
    {
        $this->image(1, ['0.60.0', '0.60', 'sha-0000001'], 900, signed: true);
        $this->image(2, ['latest', '1.0.0', '1.0', '1'], 400, signed: true);
        $this->image(3, ['main', 'sha-aaaaaaa'], 300);
        $this->image(4, ['develop', 'sha-0000004'], 200);

        $this->assertSame([], $this->deleted());
        $this->assertContains('     10  part of an image that stays', $this->output);
    }

    public function test_a_commit_image_stays_180_days_when_pushed_to_main_and_30_days_otherwise(): void
    {
        $this->image(1, ['main', 'sha-9999999'], 1);
        $this->image(2, ['sha-aaaaaaa'], 180);
        $this->image(3, ['sha-aaaaaaa1'], 181);
        $this->image(4, ['sha-bbbbbbb'], 30);
        $this->image(5, ['sha-ccccccc'], 31, signed: true);

        // The images, then the tag of the signature, then the untagged parts and the signature itself.
        $this->assertSame([30, 50, 53, 31, 32, 51, 52, 54], $this->deleted());
        $this->assertContains('  '.gmdate('Y-m-d', self::NOW - 181 * 86400).'  '.substr(self::digest(30), 7, 12).'  sha-aaaaaaa1                  commit of main older than 180 days', $this->output);
    }

    public function test_the_image_of_a_branch_stays_while_its_pull_request_is_open(): void
    {
        $this->image(1, ['main'], 1);
        $this->image(2, ['feature-lists'], 90);
        $this->image(3, ['feature-gone'], 2);
        $this->image(4, ['branch-latest'], 5);
        $this->image(5, ['from-a-fork'], 5);
        $this->pulls = ['feature/lists', 'latest'];

        $this->assertSame([50, 30, 51, 52, 31, 32], $this->deleted());
    }

    public function test_untagged_versions_go_only_when_no_image_that_stays_points_to_them(): void
    {
        $this->image(1, ['main'], 40);
        // An index that lost its tags to a newer build of the same commit: one of its parts is also a part of "main".
        $this->version(20, [], 40);
        $this->manifests[self::digest(20)] = ['manifests' => [['digest' => self::digest(11)], ['digest' => self::digest(21)]]];
        $this->version(21, [], 40);
        // A signature without a tag: it names the image it belongs to.
        $this->version(22, [], 40);
        $this->manifests[self::digest(22)] = ['subject' => ['digest' => self::digest(10)]];
        $this->version(23, [], 40);
        $this->manifests[self::digest(23)] = ['subject' => ['digest' => self::digest(20)]];

        $this->assertSame([20, 21, 23], $this->deleted());
    }

    public function test_an_index_of_indexes_keeps_everything_below_it(): void
    {
        $this->version(1, ['latest'], 40);
        $this->manifests[self::digest(1)] = ['manifests' => [['digest' => self::digest(2), 'mediaType' => 'application/vnd.oci.image.index.v1+json']]];
        $this->version(2, [], 40);
        $this->manifests[self::digest(2)] = ['manifests' => [['digest' => self::digest(3), 'mediaType' => 'application/vnd.oci.image.manifest.v1+json']]];
        $this->version(3, [], 40);
        $this->version(4, [], 40);

        $this->assertSame([4], $this->deleted());
    }

    public function test_nothing_younger_than_a_day_is_deleted(): void
    {
        $this->image(1, ['main'], 1);
        $this->image(2, ['feature-gone'], 0);
        $this->version(60, [], 0);

        $this->assertSame([], $this->deleted());
    }

    public function test_a_run_deletes_at_most_the_limit_and_images_before_their_parts(): void
    {
        $this->image(1, ['main'], 1);
        $this->image(2, ['feature-old'], 50);
        $this->image(3, ['feature-older'], 60);

        $this->assertSame([30, 20, 31], $this->deleted(limit: 3));
        $this->assertContains('3 more wait for the next run (at most 3 per run).', $this->output);
    }

    public function test_keep_commits_keeps_only_the_newest_commit_images(): void
    {
        $this->image(1, ['main', 'sha-9999999'], 1);
        $this->image(2, ['sha-aaaaaaa'], 20);
        $this->image(3, ['sha-bbbbbbb'], 10);
        $this->image(4, ['sha-ccccccc'], 5);
        $this->image(5, ['0.66.0', 'sha-ddddddd'], 3);

        $this->assertSame([], $this->deleted());
        $this->assertSame([20, 21, 22], $this->deleted(keepCommits: 2));
        $this->assertContains('  '.gmdate('Y-m-d', self::NOW - 20 * 86400).'  '.substr(self::digest(20), 7, 12).'  sha-aaaaaaa                   not one of the newest commit images', $this->output);
    }

    public function test_a_dry_run_reads_everything_page_by_page_and_deletes_nothing(): void
    {
        $this->image(1, ['main'], 1);
        for ($i = 2; $i <= 60; $i++) {
            $this->image($i, ['feature-'.$i], 40 + $i);
        }

        $this->assertSame([], $this->deleted(delete: false));
        $this->assertContains('Dry run – would delete (177):', $this->output);
        $this->assertCount(3, array_filter($this->requests, fn (string $r): bool => str_contains($r, '/versions?')), 'two pages of 100 and an empty one');
        $this->assertSame([], array_filter($this->requests, fn (string $r): bool => ! str_starts_with($r, 'GET ')));
    }

    public function test_it_stops_when_a_page_of_versions_cannot_be_read(): void
    {
        $this->image(1, ['main'], 1);
        $this->image(2, ['feature-gone'], 50);
        $this->broken['/versions?state=active&per_page=100&page=2'] = [502, 'Bad gateway'];

        $this->assertStops('was answered with 502');
    }

    public function test_it_stops_when_a_version_is_not_what_was_expected(): void
    {
        $this->image(1, ['main'], 1);
        $this->broken['/versions?state=active&per_page=100&page=1'] = [200, (string) json_encode([['id' => 7, 'name' => 'sha256:short', 'created_at' => '2026-01-01T00:00:00Z']])];

        $this->assertStops('not what was expected');
    }

    public function test_it_stops_when_the_registry_knows_tags_the_list_of_versions_does_not(): void
    {
        $this->image(1, ['main'], 1);
        $this->image(2, ['feature-gone'], 50);
        $this->broken['/tags/list?n=1000'] = [200, (string) json_encode(['tags' => ['main', 'feature-gone', '1.0.0']])];

        $this->assertStops('they differ in: 1.0.0');
    }

    public function test_it_stops_when_nothing_carries_a_release_tag_or_main_or_develop(): void
    {
        $this->image(2, ['feature-gone'], 50);

        $this->assertStops('this list cannot be right');
    }

    public function test_it_stops_when_the_manifest_of_an_image_that_stays_cannot_be_read(): void
    {
        $this->image(1, ['main'], 1);
        $this->image(2, ['feature-gone'], 50);
        $this->broken['/manifests/'.self::digest(10)] = [404, '{"errors":[]}'];

        $this->assertStops('was answered with 404');
    }

    public function test_it_stops_when_an_index_names_a_part_without_a_digest(): void
    {
        $this->image(1, ['main'], 1);
        $this->image(2, ['feature-gone'], 50);
        $this->manifests[self::digest(10)] = ['manifests' => [['size' => 3]]];

        $this->assertStops('names a part without a digest');
    }

    public function test_it_stops_without_the_commits_of_main(): void
    {
        $this->image(1, ['main'], 1);

        $this->assertStops('No commits of main', mainCommits: ['not a commit']);
        $this->assertSame([], $this->requests);
    }

    public function test_it_stops_at_the_first_deletion_that_is_refused(): void
    {
        $this->image(1, ['main'], 1);
        $this->image(2, ['feature-gone'], 50);
        $this->broken['/versions/21'] = [403, '{"message":"Forbidden"}'];

        $this->assertStops('Deleting version 21 was answered with 403: stopped after 1 deletions.', delete: true);
        $this->assertSame(['DELETE https://api.github.com/orgs/example-org/packages/container/app/versions/20', 'DELETE https://api.github.com/orgs/example-org/packages/container/app/versions/21'],
            $this->deletions());
    }

    /**
     * An image as the CI pushes it: an index (id n0) with the image itself (n1) and its attestation (n2); signed: a tag
     * (n3) with the bundle (n4).
     *
     * @param  list<string>  $tags
     */
    private function image(int $n, array $tags, int $daysOld, bool $signed = false): void
    {
        $id = $n * 10;
        $this->version($id, $tags, $daysOld);
        $this->version($id + 1, [], $daysOld);
        $this->version($id + 2, [], $daysOld);
        $this->manifests[self::digest($id)] = ['mediaType' => 'application/vnd.oci.image.index.v1+json', 'manifests' => [
            ['mediaType' => 'application/vnd.oci.image.manifest.v1+json', 'digest' => self::digest($id + 1), 'platform' => ['architecture' => 'amd64', 'os' => 'linux']],
            ['mediaType' => 'application/vnd.oci.image.manifest.v1+json', 'digest' => self::digest($id + 2), 'platform' => ['architecture' => 'unknown', 'os' => 'unknown']],
        ]];
        if ($signed) {
            $this->version($id + 3, ['sha256-'.substr(self::digest($id), 7)], $daysOld);
            $this->version($id + 4, [], $daysOld);
            $this->manifests[self::digest($id + 3)] = ['manifests' => [['mediaType' => 'application/vnd.oci.image.manifest.v1+json', 'digest' => self::digest($id + 4)]]];
            $this->manifests[self::digest($id + 4)] = ['subject' => ['digest' => self::digest($id)]];
        }
    }

    /** @param list<string> $tags */
    private function version(int $id, array $tags, int $daysOld): void
    {
        $this->versions[] = ['id' => $id, 'digest' => self::digest($id), 'tags' => $tags, 'created' => self::NOW - $daysOld * 86400 - 3600];
    }

    private static function digest(int $id): string
    {
        return 'sha256:'.hash('sha256', 'version '.$id);
    }

    /**
     * Runs the clean-up and returns the ids it deleted, in that order.
     *
     * @return list<int>
     */
    private function deleted(?int $keepCommits = null, int $limit = 300, bool $delete = true): array
    {
        $this->forget();
        $this->cleanup()->run([self::MAIN], self::NOW, $keepCommits, $limit, $delete);

        return array_map(fn (string $r): int => (int) substr($r, (int) strrpos($r, '/') + 1), $this->deletions());
    }

    /** @param list<string> $mainCommits */
    private function assertStops(string $message, array $mainCommits = [self::MAIN], bool $delete = true): void
    {
        $this->forget();
        try {
            $this->cleanup()->run($mainCommits, self::NOW, null, 300, $delete);
            $this->fail('The clean-up went on.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        if (! str_contains($message, 'Deleting version')) {
            $this->assertSame([], $this->deletions(), 'nothing is deleted');
        }
    }

    /** @return list<string> the requests that deleted something */
    private function deletions(): array
    {
        return array_values(array_filter($this->requests, fn (string $r): bool => str_starts_with($r, 'DELETE ')));
    }

    private function forget(): void
    {
        $this->requests = [];
        $this->output = [];
    }

    private function cleanup(): ImageCleanup
    {
        return new ImageCleanup($this->answer(...), function (string $line): void {
            $this->output[] = $line;
        }, 'example-org/app', 'app', 'token-of-the-workflow');
    }

    /**
     * The invented package API and registry.
     *
     * @param  list<string>  $headers
     * @return array{0: int, 1: string}
     */
    private function answer(string $method, string $url, array $headers): array
    {
        $this->requests[] = $method.' '.$url;
        foreach ($this->broken as $part => $answer) {
            if (str_ends_with($url, $part)) {
                return $answer;
            }
        }
        $json = fn (mixed $data): array => [200, (string) json_encode($data)];
        $page = preg_match('/[?&]page=(\d+)/', $url, $m) === 1 ? (int) $m[1] : 1;
        $path = (string) preg_replace('/[?].*$/', '', $url);

        if (str_starts_with($url, 'https://ghcr.io/')) {
            $this->assertNotContains('Authorization: Bearer token-of-the-workflow', $headers, 'the registry gets its own token');
            if ($path === 'https://ghcr.io/token') {
                $this->assertContains('Authorization: Basic '.base64_encode('token:token-of-the-workflow'), $headers);

                return $json(['token' => 'registry-token']);
            }
            $this->assertContains('Authorization: Bearer registry-token', $headers);
            if ($path === 'https://ghcr.io/v2/example-org/app/tags/list') {
                $tags = array_merge([], ...array_column($this->versions, 'tags'));

                return $json(['name' => 'example-org/app', 'tags' => str_contains($url, '&last=') ? null : $tags]);
            }
            $digest = substr($path, strlen('https://ghcr.io/v2/example-org/app/manifests/'));

            return isset($this->manifests[$digest]) || in_array($digest, array_column($this->versions, 'digest'), true)
                ? $json(($this->manifests[$digest] ?? []) + ['schemaVersion' => 2, 'layers' => []])
                : [404, '{"errors":[{"code":"MANIFEST_UNKNOWN"}]}'];
        }

        $this->assertContains('Authorization: Bearer token-of-the-workflow', $headers);
        if ($method === 'DELETE') {
            return [204, ''];
        }
        if ($path === 'https://api.github.com/orgs/example-org/packages/container/app/versions') {
            return $json(array_map(fn (array $v): array => [
                'id' => $v['id'], 'name' => $v['digest'], 'created_at' => gmdate('Y-m-d\TH:i:s\Z', $v['created']),
                'metadata' => ['package_type' => 'container', 'container' => ['tags' => $v['tags']]],
            ], array_slice($this->versions, ($page - 1) * 100, 100)));
        }
        if ($path === 'https://api.github.com/repos/example-org/app/pulls') {
            $pulls = array_map(fn (string $branch): array => ['number' => 1, 'head' => ['ref' => $branch, 'repo' => ['full_name' => 'example-org/app']]], $this->pulls);
            $pulls[] = ['number' => 2, 'head' => ['ref' => 'from-a-fork', 'repo' => ['full_name' => 'someone/app']]];
            $pulls[] = ['number' => 3, 'head' => ['ref' => 'fork-is-gone', 'repo' => null]];

            return $json($page === 1 ? $pulls : []);
        }

        return [404, '{"message":"Not Found"}'];
    }
}
