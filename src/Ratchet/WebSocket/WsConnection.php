<?php
namespace Ratchet\WebSocket;
use Ratchet\AbstractConnectionDecorator;
use Ratchet\ConnectionInterface;
use Ratchet\RFC6455\Messaging\DataInterface;
use Ratchet\RFC6455\Messaging\Frame;
use Ratchet\RFC6455\Messaging\FrameInterface;
use Ratchet\RFC6455\Messaging\MessageBuffer;
use Ratchet\RFC6455\Messaging\MessageInterface;

/**
 * {@inheritdoc}
 * @property \StdClass $WebSocket
 */
class WsConnection extends AbstractConnectionDecorator {
    /**
     * @var \Ratchet\RFC6455\Messaging\MessageBuffer|null
     */
    private $deflate;

    /**
     * @param \Ratchet\ConnectionInterface $conn
     * @param \Ratchet\RFC6455\Messaging\MessageBuffer|null $deflate Compresses messages when permessage-deflate was negotiated
     */
    #[HackSupportForPHP8] public function __construct(ConnectionInterface $conn, ?MessageBuffer $deflate = null) { /*
    public function __construct(ConnectionInterface $conn, MessageBuffer $deflate = null) { /**/
        parent::__construct($conn);

        $this->deflate = $deflate;
    }

    /**
     * {@inheritdoc}
     */
    public function send($msg) {
        if (!$this->WebSocket->closing) {
            if (null !== $this->deflate && $this->isWholeMessage($msg)) {
                // sendMessage marks the message compressed and resets the context when the client asked for that
                $isData = $msg instanceof DataInterface;
                $this->deflate->sendMessage($isData ? $msg->getPayload() : (string)$msg, true, $isData && Frame::OP_BINARY === $msg->getOpcode());

                return $this;
            }

            if (!($msg instanceof DataInterface)) {
                $msg = new Frame($msg);
            }

            $this->getConnection()->send($msg->getContents());
        }

        return $this;
    }

    /**
     * Control frames and fragments of a message go out uncompressed, which RFC 7692 allows for any message
     */
    private function isWholeMessage($msg) {
        if (!($msg instanceof DataInterface)) {
            return true;
        }

        if ($msg instanceof FrameInterface) {
            $complete = $msg->isFinal();
        } elseif ($msg instanceof MessageInterface) {
            $complete = $msg->isCoalesced();
        } else {
            return false;
        }

        return $complete && in_array($msg->getOpcode(), array(Frame::OP_TEXT, Frame::OP_BINARY), true);
    }

    /**
     * @param int|\Ratchet\RFC6455\Messaging\DataInterface
     */
    public function close($code = 1000) {
        if ($this->WebSocket->closing) {
            return;
        }

        if ($code instanceof DataInterface) {
            $this->send($code);
        } else {
            $this->send(new Frame(pack('n', $code), true, Frame::OP_CLOSE));
        }

        $this->getConnection()->close();

        $this->WebSocket->closing = true;
    }
}
