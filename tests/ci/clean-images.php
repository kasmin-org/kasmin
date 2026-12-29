<?php

/*
 * CI only (workflow "Clean up container images", docs/development/ci.md): deletes container images of
 * ghcr.io/<owner>/<package> that nobody needs any more. Without --delete it only prints what it would delete.
 *
 * What stays:
 *   - every image with a release tag (1.2.3, 1.2, 1, latest, 1.3.0-rc.1) or the tag main or develop: always;
 *   - the image of a commit (sha-…): 180 days when the commit was pushed to main, otherwise 30 days;
 *   - the image of a branch: while a pull request of that branch is open;
 *   - everything that is younger than a day (a build that is still being pushed);
 *   - the parts of an image that stays (an image is an index that points to untagged parts) and its signatures and
 *     attestations (a tag sha256-<digest of the image>, or a manifest whose "subject" is the image).
 * Everything else goes: first images, then signatures of images that are gone, then untagged parts, the oldest first and
 * at most --max-delete per run. The rest waits for the next run.
 *
 * It stops without deleting anything whenever an answer is not what it expects: a page that cannot be read, a version
 * without a digest, tags of the registry that the list of versions does not know (a sign that the list is incomplete –
 * the parts of an image missing from the list would look unused), a manifest of an image that stays that cannot be read.
 *
 * Usage: GITHUB_TOKEN=… php tests/ci/clean-images.php --repository=owner/name --main-commits=<file>
 *            [--package=name] [--keep-commits=N] [--max-delete=N] [--delete]
 *   --main-commits  a file with the commits that were pushed to main: git rev-list --first-parent origin/main
 *   --keep-commits  additionally keep only the newest N commit images (to tidy up once; without it only their age counts)
 * Exit code 0: done (or nothing to do), 1: stopped.
 */

final class ImageCleanup
{
    public const int DAY = 86400;

    public const int DAYS_MAIN = 180;

    public const int DAYS_OTHER = 30;

    /** The REST API allows the token of a workflow 1,000 requests an hour; listing needs some of them. */
    public const int MAX_DELETE = 800;

    private const string API = 'https://api.github.com';

    private const string REGISTRY = 'https://ghcr.io';

    private const string MANIFESTS = 'application/vnd.oci.image.index.v1+json, application/vnd.docker.distribution.manifest.list.v2+json, '
        .'application/vnd.oci.image.manifest.v1+json, application/vnd.docker.distribution.manifest.v2+json';

    private string $registryToken = '';

    /**
     * @param  Closure(string, string, list<string>): array{0: int, 1: string}  $http  method, address, headers → status, body
     * @param  Closure(string): void  $print
     */
    public function __construct(
        private readonly Closure $http,
        private readonly Closure $print,
        private readonly string $repository,
        private readonly string $package,
        private readonly string $token,
    ) {}

    /**
     * What a tag says about its image: "release" and "head" (main, develop) always stay, "commit" stays for a while,
     * "attached" belongs to another image (a signature or an attestation), "branch" is everything else.
     */
    public static function kind(string $tag): string
    {
        $lower = strtolower($tag);

        return match (true) {
            $lower === 'main', $lower === 'develop' => 'head',
            $lower === 'latest', preg_match('/^v?\d+(\.\d+){0,2}$|^v?\d+\.\d+\.\d+[-+].+$/', $lower) === 1 => 'release',
            preg_match('/^sha-[0-9a-f]{7,40}$/', $tag) === 1 => 'commit',
            preg_match('/^sha256-[0-9a-f]{64}(\..+)?$/', $tag) === 1 => 'attached',
            default => 'branch',
        };
    }

    /** The tag the CI gives the image of a pull request (the step "Publish the image?" of ci.yml). */
    public static function tagOfBranch(string $branch): string
    {
        $tag = (string) preg_replace('/[^A-Za-z0-9._-]/', '', str_replace('/', '-', $branch));

        return in_array(self::kind($tag), ['branch', 'attached'], true) && ! str_starts_with(strtolower($tag), 'sha-') ? $tag : 'branch-'.$tag;
    }

    /**
     * Decides what is deleted. Reads the manifest of every tagged image that stays (to find its parts) and of every
     * untagged version it is about to delete (to see what it belongs to).
     *
     * @param  list<array{id: int, digest: string, tags: list<string>, created: int}>  $versions
     * @param  list<string>  $openBranchTags  tags of the branches with an open pull request
     * @param  list<string>  $mainCommits  the commits pushed to main
     * @param  callable(string): array<mixed>  $manifest  the manifest of a digest; throws when it cannot be read
     * @return array{delete: list<array{id: int, digest: string, tags: list<string>, created: int, reason: string}>, kept: array<string, int>, waiting: int}
     */
    public static function plan(array $versions, array $openBranchTags, array $mainCommits, callable $manifest, int $now, ?int $keepCommits, int $limit): array
    {
        $byDigest = [];
        foreach ($versions as $version) {
            if (isset($byDigest[$version['digest']])) {
                throw new RuntimeException('The list of versions names '.$version['digest'].' twice.');
            }
            $byDigest[$version['digest']] = $version;
        }

        // The newest commit images first: --keep-commits counts them.
        $commitImages = array_values(array_filter($versions, fn (array $v): bool => in_array('commit', self::kinds($v['tags']), true) && array_intersect(self::kinds($v['tags']), ['release', 'head']) === []));
        usort($commitImages, fn (array $a, array $b): int => [$b['created'], $b['id']] <=> [$a['created'], $a['id']]);
        $rank = array_flip(array_column($commitImages, 'digest'));

        // 1. What stays because of its own tags or its age; everything else gets the reason it goes for.
        $kept = [];
        $goes = [];
        $attached = [];
        foreach ($versions as $version) {
            $digest = $version['digest'];
            [$stays, $reason] = self::judge($version, $openBranchTags, $mainCommits, $now, $keepCommits === null ? null : ($rank[$digest] ?? 0) < $keepCommits);
            if ($stays) {
                $kept[$digest] = $reason;

                continue;
            }
            $goes[$digest] = $reason;
            foreach ($version['tags'] as $tag) {
                if (self::kind($tag) === 'attached') {
                    $attached['sha256:'.substr($tag, 7, 64)][] = $digest;
                }
            }
        }

        // 2. What stays because it belongs to something that stays: parts of an index, signatures and attestations.
        $queue = array_keys($kept);
        $indexes = [];
        $read = [];
        while ($queue !== []) {
            $digest = array_shift($queue);
            foreach ($attached[$digest] ?? [] as $other) {
                if (! isset($kept[$other])) {
                    $kept[$other] = 'signature or attestation of an image that stays';
                    $queue[] = $other;
                }
            }
            // Only an index has parts: every tagged version is read, an untagged one when its index said it is one.
            if (isset($read[$digest]) || ! isset($indexes[$digest]) && ($byDigest[$digest]['tags'] ?? []) === []) {
                continue;
            }
            $read[$digest] = true;
            foreach (self::parts($manifest($digest), $digest) as $part => $isIndex) {
                if ($isIndex && ! isset($indexes[$part])) {
                    $indexes[$part] = true;
                    $queue[] = $part;
                }
                if (! isset($kept[$part])) {
                    $kept[$part] = 'part of an image that stays';
                    $queue[] = $part;
                }
            }
        }

        // 3. The rest goes: images first, then what was attached to them, then untagged parts; the oldest first.
        $candidates = array_values(array_filter($versions, fn (array $v): bool => ! isset($kept[$v['digest']])));
        usort($candidates, fn (array $a, array $b): int => [self::order($a['tags']), $a['created'], $a['id']] <=> [self::order($b['tags']), $b['created'], $b['id']]);

        $delete = [];
        $waiting = 0;
        foreach ($candidates as $version) {
            if (count($delete) >= $limit) {
                $waiting++;

                continue;
            }
            if ($version['tags'] === []) {
                // A signature can also be an untagged manifest that names its image as "subject".
                $subject = $manifest($version['digest'])['subject'] ?? null;
                $subject = is_array($subject) ? ($subject['digest'] ?? null) : null;
                if (is_string($subject) && isset($kept[$subject])) {
                    $kept[$version['digest']] = 'signature or attestation of an image that stays';

                    continue;
                }
            }
            $delete[] = $version + ['reason' => $goes[$version['digest']]];
        }

        $counts = array_count_values(array_values(array_intersect_key($kept, $byDigest)));
        arsort($counts);

        return ['delete' => $delete, 'kept' => $counts, 'waiting' => $waiting];
    }

    /**
     * Whether a version stays because of its own tags or its age, and why (or why not).
     *
     * @param  array{id: int, digest: string, tags: list<string>, created: int}  $version
     * @param  list<string>  $openBranchTags
     * @param  list<string>  $mainCommits
     * @param  bool|null  $amongNewest  with --keep-commits: whether this commit image is one of the newest N
     * @return array{0: bool, 1: string}
     */
    private static function judge(array $version, array $openBranchTags, array $mainCommits, int $now, ?bool $amongNewest): array
    {
        $kinds = self::kinds($version['tags']);
        if (in_array('release', $kinds, true)) {
            return [true, 'release'];
        }
        if (in_array('head', $kinds, true)) {
            return [true, 'newest image of main or develop'];
        }
        $age = intdiv($now - $version['created'], self::DAY);
        if ($age < 1) {
            return [true, 'younger than a day'];
        }
        if ($version['tags'] === []) {
            return [false, 'not part of an image that stays'];
        }
        $why = [];
        foreach ($version['tags'] as $tag) {
            switch (self::kind($tag)) {
                case 'commit':
                    $onMain = array_filter($mainCommits, fn (string $commit): bool => str_starts_with($commit, substr($tag, 4))) !== [];
                    $days = $onMain ? self::DAYS_MAIN : self::DAYS_OTHER;
                    if ($age <= $days && $amongNewest !== false) {
                        return [true, $onMain ? 'commit of main, up to '.self::DAYS_MAIN.' days old' : 'commit, up to '.self::DAYS_OTHER.' days old'];
                    }
                    $why[] = $age > $days ? ($onMain ? 'commit of main' : 'commit').' older than '.$days.' days' : 'not one of the newest commit images';
                    break;
                case 'branch':
                    if (in_array($tag, $openBranchTags, true)) {
                        return [true, 'branch with an open pull request'];
                    }
                    $why[] = 'branch without an open pull request';
                    break;
                default:
                    $why[] = 'signature or attestation of an image that is gone';
            }
        }

        return [false, implode(', ', array_unique($why))];
    }

    /** @param list<string> $tags */
    private static function order(array $tags): int
    {
        return $tags === [] ? 2 : (self::kinds($tags) === ['attached'] ? 1 : 0);
    }

    /**
     * @param  list<string>  $tags
     * @return list<string>
     */
    private static function kinds(array $tags): array
    {
        return array_values(array_unique(array_map(self::kind(...), $tags)));
    }

    /**
     * The manifests an index points to: digest => whether that one is an index itself.
     *
     * @param  array<mixed>  $manifest
     * @return array<string, bool>
     */
    private static function parts(array $manifest, string $digest): array
    {
        $parts = [];
        $list = $manifest['manifests'] ?? [];
        if (! is_array($list)) {
            throw new RuntimeException('The manifest of '.$digest.' has no readable list of parts.');
        }
        foreach ($list as $part) {
            $child = is_array($part) ? ($part['digest'] ?? null) : null;
            if (! is_array($part) || ! is_string($child) || preg_match('/^sha256:[0-9a-f]{64}$/', $child) !== 1) {
                throw new RuntimeException('The manifest of '.$digest.' names a part without a digest.');
            }
            $type = $part['mediaType'] ?? null;
            $type = is_string($type) ? $type : '';
            $parts[$child] = str_contains($type, 'index') || str_contains($type, 'manifest.list');
        }

        return $parts;
    }

    /**
     * Reads everything, prints the plan and – with $delete – deletes.
     *
     * @param  list<string>  $mainCommits
     */
    public function run(array $mainCommits, int $now, ?int $keepCommits, int $limit, bool $delete): void
    {
        $mainCommits = array_values(array_filter($mainCommits, fn (string $commit): bool => preg_match('/^[0-9a-f]{40}$/', $commit) === 1));
        if ($mainCommits === []) {
            throw new RuntimeException('No commits of main: without them every commit image would count as one of another branch.');
        }
        $limit = max(0, min($limit, self::MAX_DELETE));

        $versions = $this->versions();
        $this->compareWithRegistry($versions);
        if (array_filter($versions, fn (array $v): bool => array_intersect(self::kinds($v['tags']), ['release', 'head']) !== []) === []) {
            throw new RuntimeException('No version has a release tag, main or develop: this list cannot be right.');
        }
        $plan = self::plan($versions, $this->openBranchTags(), $mainCommits, $this->manifest(...), $now, $keepCommits, $limit);

        ($this->print)(sprintf('%d versions of ghcr.io/%s.', count($versions), strtolower($this->repository)));
        ($this->print)('Stay:');
        foreach ($plan['kept'] as $reason => $count) {
            ($this->print)(sprintf('  %5d  %s', $count, $reason));
        }
        ($this->print)(sprintf('%s (%d):', $delete ? 'Deleting' : 'Dry run – would delete', count($plan['delete'])));
        foreach ($plan['delete'] as $version) {
            ($this->print)(sprintf('  %s  %s  %-28s  %s', gmdate('Y-m-d', $version['created']), substr($version['digest'], 7, 12),
                $version['tags'] === [] ? '(untagged)' : implode(' ', $version['tags']), $version['reason']));
        }
        if ($plan['waiting'] > 0) {
            ($this->print)(sprintf('%d more wait for the next run (at most %d per run).', $plan['waiting'], $limit));
        }
        if (! $delete) {
            return;
        }
        $path = $this->packagePath();
        foreach ($plan['delete'] as $done => $version) {
            [$status] = ($this->http)('DELETE', self::API.$path.'/versions/'.$version['id'], $this->apiHeaders());
            if ($status !== 204) {
                throw new RuntimeException(sprintf('Deleting version %d was answered with %d: stopped after %d deletions.', $version['id'], $status, $done));
            }
        }
        ($this->print)(sprintf('Deleted %d versions.', count($plan['delete'])));
    }

    /**
     * Every version of the package, page by page.
     *
     * @return list<array{id: int, digest: string, tags: list<string>, created: int}>
     */
    private function versions(): array
    {
        $versions = [];
        $seen = [];
        foreach ($this->pages(self::API.$this->packagePath().'/versions?state=active') as $entry) {
            $id = $entry['id'] ?? null;
            $digest = $entry['name'] ?? null;
            $metadata = $entry['metadata'] ?? null;
            $container = is_array($metadata) ? ($metadata['container'] ?? null) : null;
            $tags = is_array($container) ? ($container['tags'] ?? null) : null;
            $createdAt = $entry['created_at'] ?? null;
            $created = is_string($createdAt) ? strtotime($createdAt) : false;
            if (! is_int($id) || ! is_string($digest) || preg_match('/^sha256:[0-9a-f]{64}$/', $digest) !== 1 || ! is_array($tags) || $created === false || isset($seen[$id])) {
                throw new RuntimeException('A version of the package is not what was expected: '.substr((string) json_encode($entry), 0, 300));
            }
            $seen[$id] = true;
            $versions[] = ['id' => $id, 'digest' => $digest, 'tags' => array_values(array_filter($tags, is_string(...))), 'created' => $created];
        }

        return $versions;
    }

    /**
     * The tags of the registry and of the list of versions must be the same: a second look at the same data that shows
     * when the list is incomplete (or when an image was pushed meanwhile – then the next run is right).
     *
     * @param  list<array{id: int, digest: string, tags: list<string>, created: int}>  $versions
     */
    private function compareWithRegistry(array $versions): void
    {
        $registry = [];
        $last = '';
        $before = '';
        do {
            $page = $this->json('GET', self::REGISTRY.'/v2/'.strtolower($this->repository).'/tags/list?n=1000'.($last === '' ? '' : '&last='.rawurlencode($last)), $this->registryHeaders())['tags'] ?? [];
            if (! is_array($page)) {
                throw new RuntimeException('The registry did not answer with a list of tags.');
            }
            $page = array_values(array_filter($page, is_string(...)));
            array_push($registry, ...$page);
            $before = $last;
            $last = $page === [] ? '' : $page[count($page) - 1];
        } while ($page !== [] && $last !== $before);

        $listed = array_merge(...array_column($versions, 'tags'));
        $difference = array_merge(array_diff($registry, $listed), array_diff($listed, $registry));
        if ($difference !== []) {
            throw new RuntimeException(sprintf('The registry has %d tags, the list of versions %d; they differ in: %s. Nothing is deleted – run again.',
                count(array_unique($registry)), count(array_unique($listed)), implode(', ', array_slice($difference, 0, 10))));
        }
    }

    /**
     * The tags of the images that belong to an open pull request from a branch of this repository.
     *
     * @return list<string>
     */
    private function openBranchTags(): array
    {
        $tags = [];
        foreach ($this->pages(self::API.'/repos/'.$this->repository.'/pulls?state=open') as $pull) {
            $head = $pull['head'] ?? null;
            $branch = is_array($head) ? ($head['ref'] ?? null) : null;
            if (! is_array($head) || ! is_string($branch)) {
                throw new RuntimeException('A pull request without a branch: '.substr((string) json_encode($pull), 0, 200));
            }
            // A pull request from a fork publishes no image.
            $fork = $head['repo'] ?? null;
            $from = is_array($fork) ? ($fork['full_name'] ?? null) : null;
            if (is_string($from) && strtolower($from) === strtolower($this->repository)) {
                $tags[] = self::tagOfBranch($branch);
            }
        }

        return $tags;
    }

    /** @return array<mixed> */
    private function manifest(string $digest): array
    {
        return $this->json('GET', self::REGISTRY.'/v2/'.strtolower($this->repository).'/manifests/'.$digest, [...$this->registryHeaders(), 'Accept: '.self::MANIFESTS]);
    }

    /**
     * All entries of a list of the REST API: 100 per page until a page comes back empty.
     *
     * @return list<array<mixed>>
     */
    private function pages(string $url): array
    {
        $entries = [];
        for ($page = 1; $page <= 1000; $page++) {
            $list = $this->json('GET', $url.'&per_page=100&page='.$page, $this->apiHeaders());
            if (! array_is_list($list)) {
                throw new RuntimeException('Not a list: '.$url);
            }
            if ($list === []) {
                return $entries;
            }
            foreach ($list as $entry) {
                if (! is_array($entry)) {
                    throw new RuntimeException('Not a list of entries: '.$url);
                }
                $entries[] = $entry;
            }
        }

        throw new RuntimeException('More than 1,000 pages: '.$url);
    }

    /**
     * @param  list<string>  $headers
     * @return array<mixed>
     */
    private function json(string $method, string $url, array $headers): array
    {
        [$status, $body] = ($this->http)($method, $url, $headers);
        $data = $status === 200 ? json_decode($body, true) : null;
        if (! is_array($data)) {
            throw new RuntimeException(sprintf('%s %s was answered with %d and no readable JSON.', $method, $url, $status));
        }

        return $data;
    }

    private function packagePath(): string
    {
        return '/orgs/'.explode('/', $this->repository)[0].'/packages/container/'.rawurlencode($this->package);
    }

    /** @return list<string> */
    private function apiHeaders(): array
    {
        return ['Authorization: Bearer '.$this->token, 'Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28', 'User-Agent: kasmin-ci'];
    }

    /** @return list<string> */
    private function registryHeaders(): array
    {
        if ($this->registryToken === '') {
            $token = $this->json('GET', self::REGISTRY.'/token?service=ghcr.io&scope='.rawurlencode('repository:'.strtolower($this->repository).':pull'),
                ['Authorization: Basic '.base64_encode('token:'.$this->token), 'User-Agent: kasmin-ci'])['token'] ?? null;
            if (! is_string($token) || $token === '') {
                throw new RuntimeException('The registry gave no token.');
            }
            $this->registryToken = $token;
        }

        return ['Authorization: Bearer '.$this->registryToken, 'User-Agent: kasmin-ci'];
    }
}

if (PHP_SAPI === 'cli' && realpath(is_string($_SERVER['SCRIPT_FILENAME'] ?? null) ? $_SERVER['SCRIPT_FILENAME'] : '') === __FILE__) {
    $options = getopt('', ['repository:', 'package:', 'main-commits:', 'keep-commits:', 'max-delete:', 'delete']);
    $options = is_array($options) ? $options : [];
    $option = fn (string $name, string $default = ''): string => is_string($options[$name] ?? null) ? $options[$name] : $default;
    $repository = $option('repository', (string) getenv('GITHUB_REPOSITORY'));
    $token = (string) getenv('GITHUB_TOKEN');
    $keep = $option('keep-commits');
    $max = $option('max-delete', '300');
    if (preg_match('#^[\w.-]+/[\w.-]+$#', $repository) !== 1 || $token === '' || ! is_file($option('main-commits'))
        || preg_match('/^\d*$/', $keep) !== 1 || preg_match('/^\d+$/', $max) !== 1) {
        fwrite(STDERR, "Usage: GITHUB_TOKEN=… php tests/ci/clean-images.php --repository=owner/name --main-commits=<file> [--package=name] [--keep-commits=N] [--max-delete=N] [--delete]\n");
        exit(1);
    }
    $http = function (string $method, string $url, array $headers): array {
        $curl = curl_init($url);
        if ($curl === false) {
            return [0, ''];
        }
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method === 'DELETE' ? 'DELETE' : 'GET', CURLOPT_HTTPHEADER => array_values(array_filter($headers, is_string(...))), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
        $body = curl_exec($curl);

        return [is_string($body) ? curl_getinfo($curl, CURLINFO_RESPONSE_CODE) : 0, is_string($body) ? $body : ''];
    };
    $commits = file($option('main-commits'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    try {
        (new ImageCleanup($http, function (string $line): void {
            echo $line, "\n";
        }, $repository, $option('package', explode('/', $repository)[1]), $token))
            ->run($commits === false ? [] : $commits, time(), $keep === '' ? null : (int) $keep, (int) $max, isset($options['delete']));
    } catch (RuntimeException $e) {
        fwrite(STDERR, (getenv('GITHUB_ACTIONS') === 'true' ? '::error::' : 'Stopped: ').$e->getMessage()."\n");
        exit(1);
    }
}
