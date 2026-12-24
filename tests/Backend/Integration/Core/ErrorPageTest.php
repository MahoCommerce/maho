<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

use Symfony\Component\Process\Process;

uses(Tests\MahoBackendTestCase::class);

/**
 * A PHP Error (a TypeError, a call to a method that does not exist) that stops a page must give the visitor the same
 * error page as an Exception. The tests ask a real PHP server for the page, since the page ends the PHP process.
 *
 * The page has display_errors on by default, which is the value of PHP itself when there is no php.ini.
 */

const ERROR_PAGE_TEXT = 'There has been an error processing your request';
const ERROR_PAGE_FRONT = 'tests/fixtures/error-page/front.php';
const EXCEPTION_MESSAGE = 'A private exception message';
const TYPE_ERROR_MESSAGE = 'strlen(): Argument #1 ($string) must be of type string, array given';

/**
 * @param array<string, string> $params
 * @return array{status: int, body: string, report: ?list<string>, log: string} the response, the error report that its
 *                                                                              number points to, and the PHP error log
 */
function errorPageRequest(string $address, string $logFile, array $params, string $path = '/'): array
{
    file_put_contents($logFile, '');
    $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60]]);
    $body = (string) file_get_contents("http://{$address}{$path}?" . http_build_query($params), false, $context);
    preg_match('#^HTTP/\S+ (\d+)#', http_get_last_response_headers()[0] ?? '', $status);

    $report = null;
    if (preg_match('#Error log record number: (\d+)#', $body, $number)) {
        $file = Mage::getBaseDir('var') . "/report/{$number[1]}";
        $report = array_values(array_map(strval(...), unserialize((string) file_get_contents($file), ['allowed_classes' => false])));
        unlink($file);
    }
    return ['status' => (int) ($status[1] ?? 0), 'body' => $body, 'report' => $report, 'log' => (string) file_get_contents($logFile)];
}

beforeAll(function (): void {
    $logFile = (string) tempnam(sys_get_temp_dir(), 'error-page');
    $server = new Process([
        PHP_BINARY, '-d', "error_log={$logFile}", '-d', 'error_reporting=-1', '-d', 'output_buffering=0',
        '-S', '127.0.0.1:0', ERROR_PAGE_FRONT,
    ], dirname(__DIR__, 4));
    $server->setTimeout(null);
    $server->start();
    $output = '';
    $server->waitUntil(static function (string $type, string $data) use (&$output): bool {
        $output .= $data;
        return str_contains($output, 'started');
    });
    if (!preg_match('#http://(127\.0\.0\.1:\d+)#', $output, $match)) {
        throw new RuntimeException("The PHP server did not start: {$output}");
    }
    $GLOBALS['errorPageServer'] = [$server, $match[1], $logFile];
});

afterAll(function (): void {
    [$server, , $logFile] = $GLOBALS['errorPageServer'];
    $server->stop(1);
    unlink($logFile);
    unset($GLOBALS['errorPageServer']);
});

beforeEach(function (): void {
    [, $address, $logFile] = $GLOBALS['errorPageServer'];
    $this->ask = static fn(array $params, string $path = '/'): array => errorPageRequest($address, $logFile, $params, $path);
});

it('shows the error page and writes a report', function (string $entry, string $step, string $throw, int $status, string $message): void {
    $response = ($this->ask)(['entry' => $entry, 'step' => $step, 'throw' => $throw]);

    expect($response['status'])->toBe($status)
        ->and($response['body'])->toContain(ERROR_PAGE_TEXT)
        ->and($response['body'])->not->toContain($message)
        ->and($response['body'])->not->toContain('front.php')
        ->and($response['report'][0] ?? null)->toBe($message)
        ->and($response['report'][1] ?? '')->toMatch('#^\S+/front\.php\(\d+\)\n\#0 #')
        ->and(substr_count($response['log'], 'PHP Fatal error:  Uncaught TypeError: '))->toBe($status === 500 ? 1 : 0);
})->with([
    'run' => ['run', 'dispatch'],
    'init' => ['init', 'config'],
])->with([
    'Exception' => ['Exception', 503, EXCEPTION_MESSAGE],
    'TypeError' => ['TypeError', 500, TYPE_ERROR_MESSAGE],
]);

it('ends a page that has already started with the error page', function (string $output, int $status): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => 'TypeError', 'output' => $output]);

    expect($response['status'])->toBe($status)
        ->and($response['body'])->toStartWith('START OF THE PAGE<html>')
        ->and($response['report'])->not->toBeNull()
        ->and(substr_count($response['log'], 'PHP Fatal error:'))->toBe(1);
})->with([
    'the start of the page is in a buffer' => ['buffered', 500],
    'the buffer cannot be removed' => ['locked', 500],
    // The visitor already has the status of the page
    'the start of the page is sent' => ['sent', 200],
]);

it('shows the message as text in developer mode', function (): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => 'Markup', 'developer' => '1']);

    expect($response['status'])->toBe(500)
        ->and($response['body'])->toStartWith("<pre>&lt;script&gt;alert(1)&lt;/script&gt;\n\n");
});

it('shows the error page when the installer fails', function (string $throw, int $status): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => $throw, 'installed' => '0'], '/install/');

    expect($response['status'])->toBe($status)
        ->and($response['body'])->toContain(ERROR_PAGE_TEXT)
        ->and($response['report'])->not->toBeNull();
})->with([
    'Exception' => ['Exception', 503],
    'TypeError' => ['TypeError', 500],
]);

it('sends a store that is not installed to the installer, and writes an Error to the PHP log', function (): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => 'TypeError', 'installed' => '0']);

    expect($response['status'])->toBe(302)
        ->and($response['log'])->toContain('PHP Fatal error:  Uncaught TypeError: ' . TYPE_ERROR_MESSAGE);
});

it('keeps the first error when an observer fails', function (string $installed): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => 'TypeError', 'observer' => 'fail', 'installed' => $installed]);

    expect($response['status'])->toBe(500)
        ->and($response['report'][0] ?? null)->toBe(TYPE_ERROR_MESSAGE)
        ->and($response['log'])->toContain('PHP Fatal error:  Uncaught RuntimeException: The observer failed in ');
})->with([
    'an installed store' => ['1'],
    'a store that is not installed' => ['0'],
]);

it('leaves the first error to PHP when there is no configuration yet', function (): void {
    $response = ($this->ask)(['step' => 'construct', 'throw' => 'Exception', 'installed' => '0']);

    expect($response['status'])->toBe(503)
        ->and($response['log'])->toContain('Uncaught RuntimeException: ' . EXCEPTION_MESSAGE)
        ->and(substr_count($response['log'], 'PHP Fatal error:'))->toBe(1);
});

it('ends a command with code 1 in a store that is not installed', function (): void {
    $process = new Process(
        [PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=', ERROR_PAGE_FRONT, http_build_query(['step' => 'dispatch', 'throw' => 'Exception', 'installed' => '0'])],
        dirname(__DIR__, 4),
    );
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toBe('')
        ->and($process->getErrorOutput())->toStartWith(EXCEPTION_MESSAGE . "\n\n");
});
