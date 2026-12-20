<?php

namespace App\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The fields of the event form that the tools for events and event templates share.
 */
class EventSchema
{
    /** Optional fields that can be emptied by name ("clear"). */
    public const CLEARABLE = [
        'series_id', 'organiser', 'location', 'address', 'map_url', 'contact_name', 'contact_email', 'contact_phone', 'description',
        'announce_at', 'registration_opens_at', 'registration_closes_at', 'age_reference_date', 'answers_until', 'forms_confirm_days',
        'bus_seats', 'sibling_cap_position', 'reminder_days_before', 'cancellation_text',
    ];

    /**
     * Basic data without title and dates.
     *
     * @return array<string, Type>
     */
    public static function basic(JsonSchema $schema): array
    {
        return [
            'series_id' => $schema->integer()->description('id of the event series'),
            'organiser' => $schema->string()->description('id of the person who organises the event (V14)'),
            'location' => $schema->string()->description('place'),
            'address' => $schema->string()->description('address of the place'),
            'map_url' => $schema->string()->description('link to a map (https)'),
            'contact_name' => $schema->string()->description('contact person'),
            'contact_email' => $schema->string()->description('e-mail address of the contact'),
            'contact_phone' => $schema->string()->description('phone number of the contact'),
            'description' => $schema->string()->description('description'),
            'announce_at' => $schema->string()->description('date and time from which the event is announced'),
            'registration_opens_at' => $schema->string()->description('date and time the registration opens'),
            'registration_closes_at' => $schema->string()->description('date and time the registration closes; without it the start of the event, also when the start moves. After the start is possible (late registrations): the answer then has a text in warnings – show it to the human'),
            'registration_binding' => $schema->boolean()->description('registrations are binding'),
            'age_reference_date' => $schema->string()->description('date the age limits refer to'),
            'answers_until' => $schema->string()->description('date until which forms have to be answered'),
            'forms_confirm_days' => $schema->integer()->description('forms asked for for events (e.g. with health data) have to be confirmed at most this many days before the start'),
            'roles' => $schema->array()->items($schema->object())->description('all roles of the event with a free name (V4): objects with id (an existing role) or name, kind (participant or team), capacity, reserve_places, waitlist_first (true: new registrations go to the waitlist, the team gives the places), min_age, max_age, registered_by (guardian, self or admin; by default guardian – without children self – for a participant and admin for a team), price, registration_form (id or exact name of a form with questions), event_membership_type (id or exact name of a membership type: who is no member at the start becomes a member of it for the duration of the event) with event_membership_fee (what that costs, a line of its own on the first invoice), member_discount (amount) or member_discount_percent (0–100) for members; inside a role, null empties a field'),
        ];
    }

    /**
     * Bus, discounts, cancellation, prices by age or date and the payment plan.
     *
     * @return array<string, Type>
     */
    public static function money(JsonSchema $schema): array
    {
        return [
            'bus_seats' => $schema->integer()->description('seats of the bus without the driver: a bus is booked for the event; without them there is none'),
            'sibling_mode' => $schema->string()->description('sibling discount: none, staggered or all'),
            'sibling_amount' => $schema->number()->description('amount of the sibling discount'),
            'sibling_cap_position' => $schema->integer()->description('from this child on the discount does not grow any more'),
            'sibling_min_children' => $schema->integer()->description('number of children from which the discount applies'),
            'reminder_days_before' => $schema->array()->items($schema->integer())->description('days before the due date of an invoice of this event on which the payment reminder is sent, e.g. [14, 3]; without it the setting of the organisation counts (invoice_reminder_days_before)'),
            'cancellation_fee' => $schema->number()->description('fee for a cancellation'),
            'membership_fee' => $schema->string()->enum(['included', 'extra'])->description('fee of a membership for the duration of the event (V3): included in the price (rest = price − fee) or extra'),
            'cancellation_text' => $schema->string()->description('cancellation terms, shown before cancelling'),
            'prices' => $schema->array()->items($schema->object())->description('prices by age or date; the list replaces all stored ones: objects with role, price and optionally min_age, max_age, from_date, until_date'),
            'installments' => $schema->array()->items($schema->object())->description('the payment plan: listed instalments are created or changed, the others are removed (not once they have invoices). An instalment is found by its id from get_event (without id: by its exact label; no match = new). Objects with id, label (name, unique in the plan), kind (fixed, rest or member), amount, due_date or due_days, membership_type (id or exact name), refundable, refund_until_days, confirms_place, discounts_apply (whether the sibling and member discounts are taken off this instalment; true unless given, and a discount is taken off once per person over all such instalments), paid_add_group, paid_remove_group, revenue_account and cost_center (what the instalment is booked on: id or exact name of an income account and of a cost centre)'),
        ];
    }
}
