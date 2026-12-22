<?php
namespace Ratchet\WebSocket;
use PHPUnit\Framework\TestCase;
use Ratchet\Http\HttpServer;
use Ratchet\Mock\Connection;
use Ratchet\NullComponent;

/**
 * @covers Ratchet\WebSocket\WsServer
 */
class WsServerTest extends TestCase {
    public function testUpgradeRequestIsAccepted() {
        $conn   = new Connection;
        $server = new HttpServer(new WsServer(new NullComponent));

        $server->onOpen($conn);
        $server->onMessage($conn, "GET / HTTP/1.1\r\nHost: localhost\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\nSec-WebSocket-Version: 13\r\n\r\n");

        $this->assertStringStartsWith('HTTP/1.1 101 ', $conn->last['send']);
        $this->assertFalse($conn->last['close']);
    }
}
