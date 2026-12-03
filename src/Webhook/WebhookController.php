<?php

namespace Teneo\Laravel\Webhook;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Receives a signed batch of events. Once the signature has been verified the answer is always 204, whatever
 * the batch holds: a malformed item is logged and skipped, so that the relay never counts a signed delivery as failed.
 */
final class WebhookController
{
    public function __invoke(Request $request): Response
    {
        $body = json_decode($request->getContent(), true);

        // a batch is {"events": [...]}; a bare list of events is accepted as well
        $items = is_array($body) ? ($body['events'] ?? $body) : null;

        if (! is_array($items) || ! array_is_list($items)) {
            Log::warning('Teneo webhook: the signed body is not a batch of events, nothing dispatched.');

            return response()->noContent();
        }

        $events = [];

        foreach ($items as $index => $item) {
            if (($event = EventFactory::make($item)) === null) {
                Log::warning('Teneo webhook: skipped a malformed event at position '.$index.' of the batch.');

                continue;
            }

            $events[] = $event;
        }

        // the answer goes out first; listeners run after the response is sent
        app()->terminating(static function () use ($events): void {
            foreach ($events as $event) {
                try {
                    event($event);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });

        return response()->noContent();
    }
}
