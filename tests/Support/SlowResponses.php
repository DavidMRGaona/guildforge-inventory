<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;

/**
 * An answer that trickles in: each piece of its body arrives two seconds after the one before,
 * on the test clock, so a deadline over the whole answer can be tried without waiting
 */
trait SlowResponses
{
    /**
     * @param  list<string>  $pieces
     */
    protected function slowResponse(array $pieces, string $contentType = 'application/json'): PromiseInterface
    {
        $stream = new PumpStream(static function () use (&$pieces): string|false {
            Carbon::setTestNow(Carbon::now()->addSeconds(2));

            return array_shift($pieces) ?? false;
        });

        return Create::promiseFor(new Response(200, ['Content-Type' => $contentType], $stream));
    }
}
