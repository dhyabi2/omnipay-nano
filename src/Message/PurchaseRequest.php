<?php

declare(strict_types=1);

namespace Omnipay\Nano\Message;

/**
 * Prices a payment: the response carries the raw amount and the nano: URI for the customer's wallet or a QR code.
 * Nothing is sent to a node; the payment stays pending until completePurchase() finds the block.
 */
class PurchaseRequest extends AbstractRequest
{
    public function getData()
    {
        $account = $this->validAccount();
        $amountRaw = $this->amountRaw();

        return [
            'account' => $account,
            'amount_raw' => $amountRaw,
            'transaction_id' => $this->getTransactionId(),
            // URI format: https://docs.nano.org/integration-guides/the-basics/#uri-and-qr-code-standards
            'nano_uri' => 'nano:' . $account . '?amount=' . $amountRaw,
        ];
    }

    public function sendData($data)
    {
        return $this->response = new PurchaseResponse($this, $data);
    }
}
