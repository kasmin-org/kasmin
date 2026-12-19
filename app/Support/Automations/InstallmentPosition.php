<?php

namespace App\Support\Automations;

use App\Models\Event;
use App\Models\EventInstallment;

/**
 * Which instalment an invoice run is for (B8). The automation runs for whatever event it is started with, so it cannot
 * name one instalment; it names its position in the payment plan of the event: "pos:1", "pos:2" … or "pos:last" (in
 * the order of the plan).
 */
final class InstallmentPosition
{
    /** A position: pos:1 to pos:20 or pos:last. */
    public const string PATTERN = '/^pos:([1-9]|1\d|20|last)$/';

    /** What the admin interface offers. */
    public const array CHOICES = ['pos:1', 'pos:2', 'pos:3', 'pos:last'];

    public const string DEFAULT = 'pos:1';

    public static function resolve(?Event $event, mixed $setting): ?EventInstallment
    {
        if ($event === null) {
            return null;
        }
        $setting = is_string($setting) && $setting !== '' ? $setting : self::DEFAULT;
        $plan = $event->installments()->orderBy('id')->get()->values();
        if ($setting === 'pos:last') {
            return $plan->last();
        }

        return preg_match('/^pos:(\d+)$/', $setting, $match) === 1 ? $plan->get((int) $match[1] - 1) : null;
    }

    /**
     * Options of the setting in the admin interface; a higher position set through the API is kept as a choice.
     *
     * @return array<string, string>
     */
    public static function options(mixed $current = null): array
    {
        $options = [];
        foreach (self::CHOICES as $choice) {
            $options[$choice] = (string) __('automations.installment_positions.'.$choice);
        }
        if (is_string($current) && ! isset($options[$current]) && preg_match('/^pos:(\d+)$/', $current, $match) === 1) {
            $options[$current] = (string) __('automations.installment_position_n', ['n' => $match[1]]);
        }

        return $options;
    }
}
