<?php

declare(strict_types=1);

namespace Omnipay\Nano\Message;

use Omnipay\Common\Message\AbstractResponse;

/**
 * A priced Nano payment, waiting for the customer to send it. Show getNanoUri() as a link or QR code, then call
 * completePurchase() with the same amount and transactionId to check for the block.
 */
class PurchaseResponse extends AbstractResponse
{
    public function isSuccessful()
    {
        return false;
    }

    public function isPending()
    {
        return true;
    }

    public function getTransactionId()
    {
        return $this->data['transaction_id'] ?? null;
    }

    /** The merchant's account the customer pays. */
    public function getAccount(): string
    {
        return $this->data['account'];
    }

    /** The amount to send, in raw (1 XNO = 10^30 raw). */
    public function getAmountRaw(): string
    {
        return $this->data['amount_raw'];
    }

    /** nano:<account>?amount=<raw>, for the customer's wallet or a QR code. */
    public function getNanoUri(): string
    {
        return $this->data['nano_uri'];
    }
}
