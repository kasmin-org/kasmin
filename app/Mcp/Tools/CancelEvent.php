<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('cancel_event')]
#[Description('Cancels an event (0.42): status cancelled, reminders and the waitlist stop, Kasmin holds its deferred deposits; deposits_into_result (["all"] or a list of {real_account, cost_center} from list_deferrals) are booked into the result now (needs finance:write and approvals:decide; final, only on the decision of a human). The people registered get the message "Event cancelled" unless notify is false. With cancel_registrations true the registrations are cancelled too and the open invoices are cancelled with a credit note (needs finance:write when there are open invoices). First call it with dry_run true and show the human the consequences (registrations, mails, letters, open invoices) and the deposits; act only after their approval, with confirm true.')]
#[IsDestructive]
class CancelEvent extends ApiTool
{
    public const ENDPOINT = ['POST', '/events/{event}/cancel'];

    protected string $scope = 'events:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'event' => $schema->string()->description('public id of the event')->required(),
            'deposits_into_result' => $schema->array()->description('deposits to book into the result now: ["all"], or objects {real_account: id, cost_center: id or null} as the lines of list_deferrals show them (a line can be passed as it is); leave out for none'),
            'date' => $schema->string()->description('day of that booking, YYYY-MM-DD, in an open period (default today)'),
            'reason' => $schema->string()->description('why, needed with deposits, e.g. "camp cancelled, the deposit is lost"'),
            'confirm' => $schema->boolean()->description('true to cancel – required; only after the human approved'),
            'notify' => $schema->boolean()->description('send the message "Event cancelled" to the people registered (default true)'),
            'cancel_registrations' => $schema->boolean()->description('true: also cancel the registrations still in the event and cancel its open invoices with a credit note (default false)'),
            'dry_run' => $schema->boolean()->description('true: only the consequences (registrations, mails, letters, open_invoices), nothing changes'),
        ];
    }
}
