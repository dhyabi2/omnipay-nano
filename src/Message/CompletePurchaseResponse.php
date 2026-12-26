<?php

declare(strict_types=1);

namespace Omnipay\Nano\Message;

use Omnipay\Common\Message\AbstractResponse;

/**
 * Successful once a receivable block carrying the amount was found and claimed for this payment; its hash is the
 * transaction reference. Otherwise the payment is still pending: ask again later.
 */
class CompletePurchaseResponse extends AbstractResponse
{
    public function isSuccessful()
    {
        return null !== $this->data['block'];
    }

    public function isPending()
    {
        return null === $this->data['block'];
    }

    public function getTransactionId()
    {
        return $this->data['transaction_id'];
    }

    /** The hash of the Nano block that paid. */
    public function getTransactionReference()
    {
        return $this->data['block'];
    }

    /** What the block carried, in raw: always the amount asked. */
    public function getBlockAmountRaw(): ?string
    {
        return $this->data['block_amount_raw'] ?? null;
    }

    public function getMessage()
    {
        return $this->isSuccessful() ? 'Paid by block ' . $this->data['block'] . '.' : 'No matching block yet.';
    }
}
