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

it('shows the error page and writes a report', function (
    string $entry,
    string $step,
    string $throw,
    int $status,
    string $message,
    string $displayErrors,
): void {
    $response = ($this->ask)(['entry' => $entry, 'step' => $step, 'throw' => $throw, 'display_errors' => $displayErrors]);

    expect($response['status'])->toBe($status)
        ->and($response['body'])->toContain(ERROR_PAGE_TEXT)
        ->and($response['body'])->not->toContain($message)
        ->and($response['body'])->not->toContain('front.php')
        ->and($response['report'][0] ?? null)->toBe($message)
        ->and($response['report'][1] ?? '')->toMatch('#^\S+/front\.php\(\d+\)\n\#0 #');
    if ($status === 500) {
        expect($response['log'])->toContain("PHP Fatal error:  Uncaught {$throw}: {$message} in ");
    } else {
        expect($response['log'])->toBe('');
    }
})->with([
    'run, before the config is loaded' => ['run', 'config'],
    'run, at the end of the page' => ['run', 'dispatch'],
    'init' => ['init', 'config'],
])->with([
    'Exception' => ['Exception', 503, 'A private exception message'],
    'Error' => ['Error', 500, 'A private error message'],
    'TypeError' => ['TypeError', 500, 'strlen(): Argument #1 ($string) must be of type string, array given'],
])->with([
    'display_errors on' => ['1'],
    'display_errors off' => ['0'],
]);

it('writes nothing to the PHP log when log_errors is off', function (string $observer): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => 'Error', 'log_errors' => '0', 'observer' => $observer]);

    expect($response['status'])->toBe(500)
        ->and($response['report'][0] ?? null)->toBe('A private error message')
        ->and($response['log'])->toBe('');
})->with([
    'no observer' => [''],
    'an observer that fails' => ['fail'],
]);

it('ends a page that has already started with the error page', function (string $output, string $throw, int $status): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => $throw, 'output' => $output]);

    expect($response['status'])->toBe($status)
        ->and($response['body'])->toStartWith('START OF THE PAGE<html>')
        ->and($response['body'])->toContain(ERROR_PAGE_TEXT)
        ->and($response['report'])->not->toBeNull()
        ->and(substr_count($response['log'], 'PHP Fatal error:'))->toBe($throw === 'Error' ? 1 : 0);
})->with([
    'an Exception, with the start of the page in a buffer' => ['buffered', 'Exception', 503],
    'an Error, with the start of the page in a buffer' => ['buffered', 'Error', 500],
    'an Error, with a buffer that cannot be removed' => ['locked', 'Error', 500],
    // The visitor already has the status of the page
    'an Exception, with the start of the page sent' => ['sent', 'Exception', 200],
    'an Error, with the start of the page sent' => ['sent', 'Error', 200],
]);

it('shows the message, the file and the line in developer mode', function (string $throw, int $status, string $message): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => $throw, 'developer' => '1']);

    expect($response['status'])->toBe($status)
        ->and($response['body'])->toStartWith("<pre>{$message}\n\n")
        ->and($response['body'])->toMatch('#/front\.php\(\d+\)\n\#0 #')
        ->and($response['report'])->toBeNull();
})->with([
    'Exception' => ['Exception', 503, 'A private exception message'],
    'TypeError' => ['TypeError', 500, 'strlen(): Argument #1 ($string) must be of type string, array given'],
    'a store that does not exist' => ['Store', 404, 'A private store message'],
]);

it('shows HTML in the message as text in developer mode', function (): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => 'Markup', 'developer' => '1']);

    expect($response['body'])->toStartWith("<pre>&lt;script&gt;alert(1)&lt;/script&gt;\n\n")
        ->and($response['body'])->not->toContain('<script>');
});

it('shows the message in developer mode when there is no configuration yet', function (string $entry, string $throw, int $status, string $message): void {
    $response = ($this->ask)(['entry' => $entry, 'step' => 'construct', 'throw' => $throw, 'developer' => '1']);

    expect($response['status'])->toBe($status)
        ->and($response['body'])->toStartWith("<pre>{$message}\n\n")
        ->and($response['report'])->toBeNull();
})->with([
    'run, Exception' => ['run', 'Exception', 503, 'A private exception message'],
    'run, Error' => ['run', 'Error', 500, 'A private error message'],
    'init, Error' => ['init', 'Error', 500, 'A private error message'],
]);

it('shows the error page when the installer fails', function (string $step, string $throw, int $status): void {
    $response = ($this->ask)(['step' => $step, 'throw' => $throw, 'installed' => '0'], '/install/');

    expect($response['status'])->toBe($status)
        ->and($response['body'])->toContain(ERROR_PAGE_TEXT)
        ->and($response['report'])->not->toBeNull();
})->with(['config', 'dispatch'])->with([
    'Exception' => ['Exception', 503],
    'Error' => ['Error', 500],
]);

it('gives the error to the observers', function (string $installed, string $event, string $throw, string $class): void {
    $response = ($this->ask)(
        ['step' => 'dispatch', 'throw' => $throw, 'observer' => 'log', 'installed' => $installed],
        $installed === '1' ? '/' : '/install/',
    );

    expect($response['log'])->toContain("{$event} got {$class}\n")
        ->and($response['body'])->toContain(ERROR_PAGE_TEXT);
})->with([
    'an installed store' => ['1', 'mage_run_installed_exception'],
    'the installer' => ['0', 'mage_run_exception'],
])->with([
    'Exception' => ['Exception', 'RuntimeException'],
    'TypeError' => ['TypeError', 'TypeError'],
]);

it('keeps the first error when an observer fails', function (string $installed, string $throw, string $observer, string $secondError): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => $throw, 'observer' => $observer, 'installed' => $installed]);

    $message = $throw === 'Exception' ? 'A private exception message' : 'strlen(): Argument #1 ($string) must be of type string, array given';
    expect($response['status'])->toBe($throw === 'Exception' ? 503 : 500)
        ->and($response['body'])->toContain(ERROR_PAGE_TEXT)
        ->and($response['report'][0] ?? null)->toBe($message)
        ->and($response['log'])->toContain($secondError);
})->with([
    'an installed store' => ['1'],
    'a store that is not installed' => ['0'],
])->with([
    'an observer that throws, after an Exception' => ['Exception', 'fail', 'PHP Fatal error:  Uncaught RuntimeException: The observer failed in '],
    'an observer that throws, after a TypeError' => ['TypeError', 'fail', 'PHP Fatal error:  Uncaught RuntimeException: The observer failed in '],
    'an observer that takes an Exception only, after a TypeError' => ['TypeError', 'takeException', 'must be of type Exception, TypeError given'],
]);

it('sends a store that is not installed to the installer, and writes an Error to the PHP log', function (string $throw, int $lines): void {
    $response = ($this->ask)(['step' => 'dispatch', 'throw' => $throw, 'installed' => '0', 'display_errors' => '0']);

    expect($response['status'])->toBe(302)
        ->and($response['report'])->toBeNull()
        ->and(substr_count($response['log'], 'PHP Fatal error:  Uncaught Error: A private error message in '))->toBe($lines)
        ->and(substr_count($response['log'], 'PHP Fatal error:'))->toBe($lines);
})->with([
    'Exception' => ['Exception', 0],
    'Error' => ['Error', 1],
]);

it('leaves the first error to PHP when there is no configuration yet', function (
    string $entry,
    string $throw,
    int $status,
    string $message,
    string $displayErrors,
): void {
    $response = ($this->ask)(['entry' => $entry, 'step' => 'construct', 'throw' => $throw, 'display_errors' => $displayErrors]);

    expect($response['status'])->toBe($status)
        ->and($response['log'])->toContain($message)
        ->and(substr_count($response['log'], 'PHP Fatal error:'))->toBe(1);
    if ($displayErrors === '0') {
        expect($response['body'])->toBe('');
    }
})->with(['run', 'init'])->with([
    'Exception' => ['Exception', 503, 'Uncaught RuntimeException: A private exception message in '],
    'Error' => ['Error', 500, 'Uncaught Error: A private error message in '],
])->with([
    'display_errors on' => ['1'],
    'display_errors off' => ['0'],
]);

it('leaves a page without an error alone', function (string $entry): void {
    $response = ($this->ask)(['entry' => $entry, 'step' => 'none']);

    expect($response['body'])->toEndWith('END OF THE PAGE')
        ->and($response['body'])->not->toContain(ERROR_PAGE_TEXT)
        ->and($response['log'])->toBe('');
})->with(['run', 'init']);

it('writes the message, the file and the line to STDERR on the command line', function (string $entry, string $throw, string $message): void {
    $process = new Process(
        [PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=', ERROR_PAGE_FRONT, http_build_query(['entry' => $entry, 'step' => 'config', 'throw' => $throw])],
        dirname(__DIR__, 4),
    );
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toBe('')
        ->and($process->getErrorOutput())->toStartWith("{$message}\n\n")
        ->and(substr_count($process->getErrorOutput(), $message))->toBe(1)
        ->and($process->getErrorOutput())->toMatch('#/front\.php\(\d+\)\n\#0 #');
})->with(['run', 'init'])->with([
    'Exception' => ['Exception', 'A private exception message'],
    'TypeError' => ['TypeError', 'strlen(): Argument #1 ($string) must be of type string, array given'],
]);

it('ends a command with code 1 in a store that is not installed', function (string $throw, string $message): void {
    $process = new Process(
        [PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=', ERROR_PAGE_FRONT, http_build_query(['step' => 'dispatch', 'throw' => $throw, 'installed' => '0'])],
        dirname(__DIR__, 4),
    );
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toBe('')
        ->and($process->getErrorOutput())->toStartWith("{$message}\n\n");
})->with([
    'Exception' => ['Exception', 'A private exception message'],
    'Error' => ['Error', 'A private error message'],
]);

it('writes an Error of the command line to the PHP log', function (string $step, string $throw, int $lines): void {
    [, , $logFile] = $GLOBALS['errorPageServer'];
    file_put_contents($logFile, '');
    $process = new Process(
        [PHP_BINARY, '-d', "error_log={$logFile}", ERROR_PAGE_FRONT, http_build_query(['step' => $step, 'throw' => $throw])],
        dirname(__DIR__, 4),
    );
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toStartWith('A private ')
        ->and(substr_count((string) file_get_contents($logFile), 'PHP Fatal error:  Uncaught Error: A private error message in '))->toBe($lines);
})->with(['construct', 'config', 'dispatch'])->with([
    'Exception' => ['Exception', 0],
    'Error' => ['Error', 1],
]);
