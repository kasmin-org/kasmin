<?php

namespace App\Models;

use App\Support\System\NotificationTargets;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $level
 * @property array<string, string> $title
 * @property array<string, string> $message
 * @property string|null $url the goal of the button (package 16: a setting or page in Kasmin where there is one)
 * @property string|null $action what the button says: a key of system.notification_actions (NotificationTargets)
 * @property string|null $second_url the small second link: the guide, or the system status
 * @property string|null $second_action what the second link says
 * @property Carbon|null $resolved_at
 */
class SystemNotification extends BaseModel
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['title' => 'array', 'message' => 'array', 'resolved_at' => 'datetime'];
    }

    public function text(string $field, ?string $locale = null): string
    {
        $values = $this->getAttribute($field);
        $locale ??= app()->getLocale();

        return (string) ($values[$locale] ?? $values['en'] ?? reset($values));
    }

    /**
     * Package 16: the button and the small second link, each with the label that names its goal. A link outside Kasmin (the
     * documentation) opens in a new tab.
     *
     * @return list<array{url: string, label: string, external: bool}>
     */
    public function links(?string $locale = null): array
    {
        $links = [];
        foreach ([[$this->url, $this->action], [$this->second_url, $this->second_action]] as [$url, $action]) {
            if (! is_string($url) || $url === '') {
                continue;
            }
            $external = ! str_starts_with($url, rtrim(url('/'), '/').'/') && ! str_starts_with($url, '/');
            $label = is_string($action) && in_array($action, NotificationTargets::ACTIONS, true) ? 'system.notification_actions.'.$action
                : ($external ? 'system.notification_actions.guide_open' : 'system.notification_actions.open');
            $links[] = ['url' => $url, 'label' => (string) __($label, [], $locale), 'external' => $external];
        }

        return $links;
    }
}
