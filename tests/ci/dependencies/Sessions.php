<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use RuntimeException;

/** Puts texts one after the other into files the reading tool can open at once, and the files into the sessions. */
final class Sessions
{
    /** The reading tool of Claude gives 25 000 tokens at once; built code needs almost one for every character. */
    private const int PIECE = 30_000;

    /** @var list<list<string>> the names of the files of each session */
    private array $sessions = [[]];

    private int $size = 0;

    private int $files = 0;

    private string $piece = '';

    private string $kind = '';

    public function __construct(private readonly string $dir) {}

    /** @param int|null $most only when it fits completely into so many sessions */
    public function add(string $kind, string $title, string $text, ?int $most = null): bool
    {
        if ($most !== null && $this->size + strlen($this->piece) + strlen($title) + strlen($text) > Review::PER_SESSION * (1 + $most - count($this->sessions)) - self::PIECE) {
            return false;
        }
        if ($kind !== $this->kind) {
            $this->flush();
            $this->kind = $kind;
        }
        $head = "=== {$title}\n";
        foreach (explode("\n", rtrim($text, "\n")) as $line) {
            if (strlen($this->piece) + strlen($head) + strlen($line) > self::PIECE) {
                $this->flush();
                $head = $head === '' ? "=== {$title} (goes on)\n" : $head;
            }
            $this->piece .= $head.$line."\n";
            $head = '';
        }

        return true;
    }

    /** What follows is read by another session. */
    public function close(): void
    {
        $this->flush();
        if ($this->sessions[count($this->sessions) - 1] !== []) {
            $this->sessions[] = [];
            $this->size = 0;
        }
    }

    public function count(): int
    {
        return count($this->sessions);
    }

    /** @return list<list<string>> */
    public function finish(): array
    {
        $this->flush();

        return array_values(array_filter($this->sessions, fn (array $files): bool => $files !== []));
    }

    private function flush(): void
    {
        if ($this->piece === '') {
            return;
        }
        if ($this->size + strlen($this->piece) > Review::PER_SESSION) {
            $this->sessions[] = [];
            $this->size = 0;
        }
        $folder = $this->dir.'/session-'.count($this->sessions);
        if (! is_dir($folder) && ! mkdir($folder, 0755, true)) {
            throw new RuntimeException("{$folder} could not be made");
        }
        $name = sprintf('%s-%03d.txt', $this->kind, ++$this->files);
        Review::write("{$folder}/{$name}", $this->piece);
        $this->sessions[count($this->sessions) - 1][] = $name;
        $this->size += strlen($this->piece);
        $this->piece = '';
    }
}
