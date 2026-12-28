<?php

declare(strict_types=1);

/**
 * Non-blocking async work in a GUI application.
 *
 * The GUI remains responsive while a simulated HTTP request progresses in
 * steps via Loop::repeat() and marshals completion back with Loop::defer().
 * Never call blocking sleep() or synchronous I/O inside a Loop callback, as
 * that freezes the native GUI thread.
 *   php examples/async-http.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Libui\Box;
use Libui\Button;
use Libui\Entry;
use Libui\Ffi;
use Libui\Label;
use Libui\Loop;
use Libui\ProgressBar;
use Libui\Window;

Ffi::init();

$window = new Window('Async HTTP Demo', 400, 300, hasMenubar: false);
$window->setMargined(true);

$box = new Box(padded: true);

$label = new Label('Click "Fetch" to simulate a non-blocking HTTP request');
$entry = new Entry();
$entry->setText('https://httpbin.org/get');

$button = new Button('Fetch');
$progress = new ProgressBar();
$progress->setValue(0);
$status = new Label('Ready');

$box->append($label);
$box->append($entry);
$box->append($button);
$box->append($progress);
$box->append($status);

$window->setChild($box);

$state = new class {
    public ?int $activeTimerId = null;
    public bool $closed = false;

    public function isClosed(): bool
    {
        return $this->closed;
    }
};

$window->onClose(static function () use ($state): void {
    $state->closed = true;
    if ($state->activeTimerId !== null) {
        Loop::cancel($state->activeTimerId);
        $state->activeTimerId = null;
    }
});

// Simulate a non-blocking HTTP request with periodic progress ticks and a deferred completion callback.
$button->onClicked(static function () use ($entry, $progress, $status, $state): void {
    if ($state->activeTimerId !== null) {
        Loop::cancel($state->activeTimerId);
        $state->activeTimerId = null;
    }

    $url = $entry->text();
    $step = 0;
    $totalSteps = 10;

    $progress->setValue(0);
    $status->setText("Connecting to {$url}...");

    $state->activeTimerId = Loop::repeat(100, static function () use (&$step, $totalSteps, $state, $url, $progress, $status): bool {
        if ($state->isClosed()) {
            return false;
        }

        $step++;
        $percent = (int) (($step / $totalSteps) * 100);
        $progress->setValue($percent);
        $status->setText(sprintf('Fetching %s... %d%%', $url, $percent));

        if ($step < $totalSteps) {
            return true;
        }

        $state->activeTimerId = null;
        $response = 'Mock response from ' . $url;

        // Marshal the final UI update onto the next event-loop tick.
        Loop::defer(static function () use ($state, $status, $response): void {
            if ($state->isClosed()) {
                return;
            }
            $status->setText('Success! Received ' . strlen($response) . ' bytes');
        });

        return false;
    });
});

$window->run();
