<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * N10 (19): the glossary term "Ferienlager" (B9) instead of "Lager". New installations get the new standard names; this
 * migration renames the standard names stored by earlier versions – only where they are still exactly the old standard text.
 * A name the organisation changed stays as it is. A second run changes nothing (the old texts are gone then).
 *
 * - the role `camp_leader`: "Lagerleitung" → "Leitung", "Camp leader" → "Leader" (also in the texts per language up to 0.27);
 * - the event type of the camp: "Lager (Kinder, mit Übernachtung)" → "Ferienlager (Kinder, mit Übernachtung)".
 */
return new class extends Migration
{
    /** Old standard name => new standard name of the role camp_leader. */
    private const array ROLE = ['Lagerleitung' => 'Leitung', 'Camp leader' => 'Leader'];

    /** Old standard title => new standard title of the event type of the camp. */
    private const array EVENT_TYPE = ['Lager (Kinder, mit Übernachtung)' => 'Ferienlager (Kinder, mit Übernachtung)'];

    public function up(): void
    {
        if (Schema::hasTable('roles')) {
            foreach (DB::table('roles')->where('key', 'camp_leader')->get(['id', 'name']) as $role) {
                $name = is_string($role->name) ? $this->renamed($role->name) : null;
                if ($name !== null) {
                    DB::table('roles')->where('id', $role->id)->update(['name' => $name]);
                }
            }
        }
        if (Schema::hasTable('events')) {
            foreach (self::EVENT_TYPE as $old => $new) {
                // Compared again in PHP: MariaDB and MySQL compare text without regard to case.
                foreach (DB::table('events')->where('is_template', true)->where('title', $old)->get(['id', 'title']) as $type) {
                    if ($type->title === $old) {
                        DB::table('events')->where('id', $type->id)->update(['title' => $new]);
                    }
                }
            }
        }
    }

    /** The stored name with the new standard name, or null if it is not an old standard name (OneText: JSON text, texts per language or plain text). */
    private function renamed(string $stored): ?string
    {
        $decoded = json_decode($stored, true);
        if (is_array($decoded)) {
            $changed = false;
            foreach ($decoded as $locale => $text) {
                if (is_string($text) && isset(self::ROLE[$text])) {
                    $decoded[$locale] = self::ROLE[$text];
                    $changed = true;
                }
            }

            return $changed ? $this->encode($decoded) : null;
        }
        $text = is_string($decoded) ? $decoded : $stored;

        return isset(self::ROLE[$text]) ? $this->encode(self::ROLE[$text]) : null;
    }

    /** @param  string|array<array-key, mixed>  $value */
    private function encode(string|array $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
};
