<?php

declare(strict_types=1);

namespace Omnipay\Nano\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Exception\InvalidResponseException;

/**
 * Asks the node for a confirmed block sent to the merchant's account, not yet received, carrying exactly the
 * payment's amount and not already used for another payment. The block found is claimed for this transactionId.
 *
 * The match is exact on purpose: with "at least", an order left unpaid would take the next, larger payment made
 * for someone else. An over- or underpayment stays pending, for the merchant to settle by hand.
 */
class CompletePurchaseRequest extends AbstractRequest
{
    public function getData()
    {
        $this->validate('transactionId', 'rpcUrl', 'claims');

        return [
            'account' => $this->validAccount(),
            'amount_raw' => $this->amountRaw(),
            'transaction_id' => (string) $this->getTransactionId(),
        ];
    }

    public function sendData($data)
    {
        $body = $this->rpc([
            'action' => 'receivable',
            'account' => $data['account'],
            'threshold' => $data['amount_raw'],
            // No "count": the node then returns every block, so a backlog of other payments cannot hide this one.
            'include_only_confirmed' => 'true',
        ]);

        // A node answers an empty result with "" rather than {}.
        $blocks = $body['blocks'] ?? null;
        $data['block'] = null;

        if (is_array($blocks)) {
            foreach ($blocks as $hash => $amount) {
                $hash = (string) $hash;

                if (!is_string($amount) || 1 !== preg_match('/^[0-9]+$/D', $amount)
                    || 1 !== preg_match('/^[0-9A-Fa-f]{64}$/D', $hash)) {
                    continue;
                }

                if (0 === self::compareRaw($amount, $data['amount_raw'])
                    && $this->getClaims()->claim($hash, $data['transaction_id'])) {
                    $data['block'] = strtoupper($hash);
                    $data['block_amount_raw'] = $amount;
                    break;
                }
            }
        }

        return $this->response = new CompletePurchaseResponse($this, $data);
    }

    /**
     * @param array<string, string> $payload
     * @return array<string, mixed>
     * @throws InvalidResponseException
     */
    private function rpc(array $payload): array
    {
        $response = $this->httpClient->request(
            'POST',
            (string) $this->getRpcUrl(),
            ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR)
        );

        $status = $response->getStatusCode();

        if ($status < 200 || $status >= 300) {
            throw new InvalidResponseException('The Nano node answered HTTP ' . $status . '.');
        }

        try {
            $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidResponseException('The Nano node answered with something other than JSON.', 0, $e);
        }

        if (!is_array($body)) {
            throw new InvalidResponseException('The Nano node answered with something other than a JSON object.');
        }

        if (isset($body['error'])) {
            throw new InvalidResponseException('The Nano node answered with an error: ' . (is_string($body['error']) ? $body['error'] : 'unknown'));
        }

        return $body;
    }
}
