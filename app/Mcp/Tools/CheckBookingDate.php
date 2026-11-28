<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('check_booking_date')]
#[Description('Says which period of the accounting a day belongs to and whether something can be booked on it (an open period): bookable, the period with its dates (else the first or last one in the way) and the message a booking on the day would get. Kasmin never creates a period by itself; use it before create_booking, approve_expense_claim, pay_expense_claims, create_advance, settle_advance or reverse_booking.')]
#[IsReadOnly]
class CheckBookingDate extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/booking-date'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('the day (YYYY-MM-DD)')->required(),
        ];
    }
}
