<?php
namespace Ratchet\WebSocket;
use Ratchet\Mock\Connection;
use Ratchet\RFC6455\Handshake\PermessageDeflateOptions;
use Ratchet\RFC6455\Messaging\CloseFrameChecker;
use Ratchet\RFC6455\Messaging\MessageBuffer;
use Ratchet\RFC6455\Messaging\MessageInterface;
use GuzzleHttp\Psr7\Message;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;

/**
 * @covers Ratchet\WebSocket\WsServer
 * @covers Ratchet\WebSocket\WsConnection
 */
class WsServerTest extends TestCase {
    public function testPerMessageDeflateCompressesBothWays() {
        if (!PermessageDeflateOptions::permessageDeflateSupported()) {
            $this->markTestSkipped('permessage-deflate is not supported');
        }

        $server = new WsServer($this->echoComponent());
        $server->enablePerMessageDeflate();
        $conn = new Connection;

        $response = $this->handshake($server, $conn);
        $this->assertSame(101, $response->getStatusCode());
        $this->assertStringStartsWith('permessage-deflate', $response->getHeaderLine('Sec-WebSocket-Extensions'));

        $replies = array();
        $client = new MessageBuffer(
            new CloseFrameChecker,
            function(MessageInterface $msg) use (&$replies) {
                $replies[] = $msg->getPayload();
            },
            null,
            false,
            null,
            null,
            null,
            function($data) use ($server, $conn) {
                $server->onMessage($conn, $data);
            },
            PermessageDeflateOptions::fromRequestOrResponse($response)[0]
        );

        $text = str_repeat('Hello compression ', 100);
        $client->sendMessage($text);

        $reply = $conn->last['send'];
        $this->assertSame(0x40, ord($reply[0]) & 0x40, 'RSV1 marks the reply compressed');
        $this->assertLessThan(strlen($text), strlen($reply));

        $client->onData($reply);
        $this->assertSame(array($text), $replies);
    }

    public function testPerMessageDeflateIsOffByDefault() {
        $conn = new Connection;
        $response = $this->handshake(new WsServer($this->echoComponent()), $conn);

        $this->assertSame(101, $response->getStatusCode());
        $this->assertFalse($response->hasHeader('Sec-WebSocket-Extensions'));
    }

    private function echoComponent() {
        $component = $this->getMockBuilder('Ratchet\MessageComponentInterface')->getMock();
        $component->expects($this->any())->method('onMessage')->will($this->returnCallback(function($from, $msg) {
            $from->send($msg);
        }));

        return $component;
    }

    private function handshake(WsServer $server, Connection $conn) {
        $server->onOpen($conn, new Request('GET', '/', array(
            'Host'                     => 'socketo.me',
            'Upgrade'                  => 'websocket',
            'Connection'               => 'Upgrade',
            'Sec-WebSocket-Key'        => 'dGhlIHNhbXBsZSBub25jZQ==',
            'Sec-WebSocket-Version'    => '13',
            'Sec-WebSocket-Extensions' => 'permessage-deflate; client_max_window_bits',
        )));

        return Message::parseResponse($conn->last['send']);
    }
}
