<?php

namespace App\Http\Controllers\Api;

use App\Models\OutgoingMail;
use App\Support\Api\ApiContext;
use App\Support\Mail\HeldMails;
use Illuminate\Http\JsonResponse;

/**
 * The mails and letters that wait for an approval (N11, F43): what a token "Send mails only after approval" would send. Reading needs
 * mail:read; deciding needs mail:write and approvals:decide – a token without it cannot release what it set off itself.
 */
class HeldMailsController extends ApiController
{
    /** The mails that wait, the oldest first, with their text and what has changed since they were written. */
    public function index(): JsonResponse
    {
        $this->scope('mail:read');

        return response()->json(['data' => HeldMails::waiting()->with(['person', 'heldBy'])->limit(200)->get()->map(self::present(...))->values()]);
    }

    /** Sends a waiting mail, or puts a letter to print. */
    public function approve(int $mail): JsonResponse
    {
        return $this->decide($mail, HeldMails::approve(...));
    }

    /** Discards a waiting mail: it is never sent. */
    public function discard(int $mail): JsonResponse
    {
        return $this->decide($mail, HeldMails::discard(...));
    }

    /** @param  \Closure(OutgoingMail): bool  $decide */
    private function decide(int $id, \Closure $decide): JsonResponse
    {
        $this->scope('mail:write');
        ApiContext::require('approvals:decide');
        $mail = OutgoingMail::query()->whereNull('mailing_id')->findOrFail($id);
        abort_unless($decide($mail), 409, 'This mail no longer waits for an approval.');

        return response()->json(['data' => self::present($mail->refresh())]);
    }

    /** @return array<string, mixed> */
    private static function present(OutgoingMail $mail): array
    {
        return ['id' => $mail->id, 'to_name' => $mail->to_name, 'to' => $mail->to_address, 'channel' => $mail->channel, 'person' => $mail->person?->public_id, 'subject' => $mail->subject,
            'text' => MailLogController::withoutPersonalLinks($mail->text), 'status' => $mail->status, 'token' => $mail->heldBy?->name,
            'created_at' => $mail->created_at?->toIso8601String(), 'changed_since' => HeldMails::changed($mail)];
    }
}
