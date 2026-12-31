<?php

namespace App\Support\Mail\Direct;

use App\Support\System\Docs;

/**
 * The result of one check in a form that can be kept and shown in either language: what was found as a code, the values for its sentence,
 * the record in the DNS and the one it should be.
 */
final readonly class CheckResult
{
    public const string OK = 'ok';

    public const string INFO = 'info';

    public const string WARNING = 'warning';

    public const string ERROR = 'error';

    /** Section of the documentation for each check (docs/installation/mail-server.md, in both languages). */
    public const array ANCHORS = ['port' => 'port-25', 'name' => 'ptr', 'mx' => 'mx', 'spf' => 'spf', 'dkim' => 'dkim', 'dmarc' => 'dmarc'];

    /**
     * @param  string  $check  port, name, mx, spf, dkim, dmarc
     * @param  string  $code  the sentence: mail_check.says.<check>.<code>
     * @param  array<string, string>  $values
     * @param  string|null  $found  the record as the DNS has it
     * @param  list<string>  $notes  more sentences: mail_check.notes.<note>
     * @param  bool  $delayed  answered by a resolver, which may still know an older state
     * @param  list<string>  $servers  the name servers that answered
     */
    public function __construct(
        public string $check,
        public string $status,
        public string $code,
        public array $values = [],
        public ?string $found = null,
        public ?ProposedRecord $proposal = null,
        public array $notes = [],
        public bool $delayed = false,
        public array $servers = [],
    ) {}

    /**
     * @param  list<string>  $notes  put before those it has
     * @param  array<string, string>  $values  instead of those it has
     * @param  list<string>  $without  notes it loses
     */
    public function with(?string $status = null, ?string $code = null, array $notes = [], array $values = [], array $without = []): self
    {
        return new self($this->check, $status ?? $this->status, $code ?? $this->code, $values + $this->values, $this->found, $this->proposal,
            [...$notes, ...array_values(array_diff($this->notes, $without))], $this->delayed, $this->servers);
    }

    public function title(): string
    {
        return (string) __('mail_check.titles.'.$this->check);
    }

    /** What is the matter, in one sentence. */
    public function sentence(): string
    {
        return $this->text('mail_check.says.'.$this->check.'.'.$this->code);
    }

    /** What to do, or what it means; empty where the sentence says it all. */
    public function advice(): string
    {
        $key = 'mail_check.advice.'.$this->check.'.'.$this->code;
        $text = $this->text($key);

        return $text === $key ? '' : $text;
    }

    /** @return list<string> */
    public function hints(): array
    {
        return array_map(fn (string $note): string => $this->text('mail_check.notes.'.$note), $this->notes);
    }

    public function docs(): string
    {
        // Where DMARC can do more than it does now, the way there matters, not what it is.
        return Docs::url('installation/mail-server').'#'.($this->check === 'dmarc' && $this->status !== self::OK ? 'dmarc-strict' : self::ANCHORS[$this->check]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['check' => $this->check, 'status' => $this->status, 'code' => $this->code, 'values' => $this->values, 'found' => $this->found,
            'proposal' => $this->proposal === null ? null : ['name' => $this->proposal->name, 'parts' => $this->proposal->parts],
            'notes' => $this->notes, 'delayed' => $this->delayed, 'servers' => $this->servers];
    }

    /** Null for what toArray() did not write. */
    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data) || ! is_string($data['check'] ?? null) || ! isset(self::ANCHORS[$data['check']]) || ! is_string($data['status'] ?? null) || ! is_string($data['code'] ?? null)) {
            return null;
        }
        $texts = fn (mixed $list): array => is_array($list) ? array_filter($list, is_string(...)) : [];
        $proposal = is_array($data['proposal'] ?? null) && is_string($data['proposal']['name'] ?? null) && is_array($data['proposal']['parts'] ?? null) ? $data['proposal'] : null;
        $parts = [];
        foreach ($proposal['parts'] ?? [] as $part) {
            if (is_array($part) && is_string($part['text'] ?? null)) {
                $parts[] = ['text' => $part['text'], 'added' => ($part['added'] ?? false) === true];
            }
        }
        $values = [];
        foreach ($texts($data['values'] ?? null) as $name => $value) {
            $values[(string) $name] = $value;
        }

        return new self($data['check'], $data['status'], $data['code'], $values, is_string($data['found'] ?? null) ? $data['found'] : null,
            $proposal === null ? null : new ProposedRecord($proposal['name'], $parts), array_values($texts($data['notes'] ?? null)), ($data['delayed'] ?? false) === true, array_values($texts($data['servers'] ?? null)));
    }

    private function text(string $key): string
    {
        return (string) __($key, $this->values);
    }
}
