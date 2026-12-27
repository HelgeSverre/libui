<?php

declare(strict_types=1);

namespace Libui\Tests\Support;

/**
 * Stream filter that discards everything written through it. Used to swallow
 * the FFI-callback guard's expected STDERR diagnostics during exception-handling
 * tests.
 *
 * @internal
 */
final class SwallowFilter extends \php_user_filter
{
    /**
     * @param resource $in
     * @param resource $out
     * @param int $consumed
     */
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        // Drain the input buckets without forwarding them to $out.
        while (true) {
            $bucket = stream_bucket_make_writeable($in);
            if ($bucket === null) {
                break;
            }
            $consumed += $bucket->datalen;
        }

        return \PSFS_PASS_ON;
    }
}
