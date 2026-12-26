# Omnipay: Nano

**Nano (XNO) gateway for the [Omnipay](https://github.com/thephpleague/omnipay) PHP payment processing library**

The customer sends XNO straight to the merchant's Nano account: no card, no sign-up and no fee, and a transfer
settles in about a second. The gateway only reads from a Nano node over its
[RPC](https://docs.nano.org/commands/rpc-protocol/). It holds no keys and never sends funds.

## Installation

The package is not on Packagist yet, so add the repository to your `composer.json`:

```json
{
    "repositories": [{ "type": "vcs", "url": "https://github.com/dhyabi2/omnipay-nano" }],
    "require": { "dhyabi2/omnipay-nano": "dev-main" }
}
```

It needs PHP 8.1+ and `omnipay/common` 3.2+, and you also need a PSR-18 HTTP client such as
`php-http/guzzle7-adapter`, as for any Omnipay gateway.

## Usage

```php
use Omnipay\Nano\FileBlockClaims;
use Omnipay\Omnipay;

$gateway = Omnipay::create('\Omnipay\Nano\Gateway');
$gateway->initialize([
    'account' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3', // your account
    'rpcUrl' => 'https://your-node.example/rpc',                                     // a node you trust
]);
$gateway->setClaims(new FileBlockClaims('/var/lib/shop/nano-claims'));

// 1. Price the order and show the customer the nano: URI (as a link or a QR code).
$response = $gateway->purchase(['amount' => '2.5', 'currency' => 'XNO', 'transactionId' => $order->id])->send();
$response->isPending();     // true
$response->getNanoUri();    // nano:nano_3t6k...?amount=2500000000000000000000000000000

// 2. Later (on a timer, or when the customer clicks "I paid"), check for the block.
$response = $gateway->completePurchase(['amount' => '2.5', 'currency' => 'XNO', 'transactionId' => $order->id])->send();
if ($response->isSuccessful()) {
    $blockHash = $response->getTransactionReference();
}
```

`purchase()` makes no network call. `completePurchase()` asks the node (`receivable`, confirmed blocks only) for
a block sent to the account and not yet received that carries exactly the amount. The block's hash becomes the
transaction reference. Once a payment succeeds, store the reference and stop polling for that order.

The match is exact on purpose. With "at least", an order left unpaid would take the next, larger payment made for
someone else. An overpayment or an underpayment therefore stays pending, for you to settle by hand.

The `account` is checked, including its Blake2b checksum; an `xrb_` address is written as `nano_`.

## Amounts

The currency must be `XNO`. Amounts use 30 decimals, so an amount maps exactly to raw (1 XNO = 10^30 raw):
`'2.5'` is 2500000000000000000000000000000 raw and `'0.000000000000000000000000000001'` is 1 raw. Amounts finer
than one raw, or larger than an account can hold (2^128 - 1 raw), are refused.

## One block, one payment

Every payment goes to the same account, and a Nano block carries no reference, so the amount is the reference:

- **Give every open order a distinct amount**, for example by varying the last raw digits (the `nano:` URI carries
  the exact amount to the wallet). Two open orders with the same amount cannot be told apart: whichever is checked
  first gets the first matching block.
- The gateway claims each block for the `transactionId` it paid (`BlockClaims`) and skips a block another payment
  already holds, so one transfer can never pay two orders.
  - `FileBlockClaims` keeps one file per block, created atomically. Keep its directory for as long as you keep
    payments.
  - For several servers, implement `BlockClaims` on your database.
  - `InMemoryBlockClaims` is for tests.
- A block the merchant's wallet has already received is no longer receivable, so confirm payments before your wallet
  receives them.

## Tests

`composer install && vendor/bin/phpunit` runs 62 tests, Omnipay's own `GatewayTestCase` among them, against mocked
node responses. The tests pass on PHP 8.1 and 8.5.

The `e2e/` scripts check the gateway against a real `nano_node` V28.2 on its dev network:

1. A send from the dev genesis account to the merchant account.
2. A cheaper unpaid order, checked first, stays pending.
3. `completePurchase` for the paid order finds the block.
4. A second order with the same amount stays pending.
5. An order for a larger amount stays pending.

## License

MIT
