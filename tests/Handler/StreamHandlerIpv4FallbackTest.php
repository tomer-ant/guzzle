<?php

declare(strict_types=1);

namespace GuzzleHttp\Tests\Handler;

use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Handler\StreamHandler;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;

/**
 * @covers \GuzzleHttp\Handler\StreamHandler
 */
class StreamHandlerIpv4FallbackTest extends TestCase
{
    public function testUsesIpv4WhenIpv6DoesNotAnswer(): void
    {
        $context = \stream_context_create(['socket' => ['backlog' => 1]]);
        $ipv6 = @\stream_socket_server('tcp://[::1]:0', $code, $message, \STREAM_SERVER_BIND | \STREAM_SERVER_LISTEN, $context);
        if ($ipv6 === false) {
            self::markTestSkipped('IPv6 is not available.');
        }
        $port = \substr((string) \strrchr((string) \stream_socket_get_name($ipv6, false), ':'), 1);
        $ipv4 = \stream_socket_server('tcp://127.0.0.1:'.$port);

        // A full backlog drops further connection attempts.
        $clients = [];
        do {
            $clients[] = $client = \stream_socket_client('tcp://[::1]:'.$port, $code, $message, 1, \STREAM_CLIENT_CONNECT | \STREAM_CLIENT_ASYNC_CONNECT);
            $read = $except = null;
            $write = [$client];
        } while (\count($clients) < 20 && \stream_select($read, $write, $except, 0, 100000) === 1);
        if (\count($clients) === 20) {
            self::markTestSkipped('A full backlog does not drop connection attempts here.');
        }

        try {
            // libcurl resolves names under localhost to ::1 and 127.0.0.1.
            (new StreamHandler())(new Request('GET', 'http://test.localhost:'.$port), ['stream' => true, 'timeout' => 1.5])->wait();
            self::fail('No server answers the request.');
        } catch (NetworkTimeoutException $e) {
        }

        // The first connection only looks for an address that answers.
        \stream_socket_accept($ipv4, 1);
        self::assertSame("GET / HTTP/1.1\r\n", \fgets(\stream_socket_accept($ipv4, 1)));
    }
}
