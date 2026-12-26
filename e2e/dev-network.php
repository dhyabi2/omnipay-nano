<?php
// End to end against a real nano_node on its dev network: php e2e/dev-network.php <rpcUrl> <expectedBlockHash>
require __DIR__ . '/../vendor/autoload.php';

use Omnipay\Nano\Gateway;
use Omnipay\Nano\InMemoryBlockClaims;
use Omnipay\Omnipay;

[, $rpcUrl, $expected] = $argv;
$gateway = Omnipay::create('\\' . Gateway::class);
$gateway->initialize(['account' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3', 'rpcUrl' => $rpcUrl]);
$gateway->setClaims(new InMemoryBlockClaims());

$priced = $gateway->purchase(['amount' => '2.5', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();
echo $priced->getNanoUri(), "\n";

// An unpaid, cheaper order is checked first: it must not take the 2.5 XNO block.
$cheap = $gateway->completePurchase(['amount' => '2.4', 'currency' => 'XNO', 'transactionId' => 'order-0'])->send();
$paid = $gateway->completePurchase(['amount' => '2.5', 'currency' => 'XNO', 'transactionId' => 'order-1'])->send();
$other = $gateway->completePurchase(['amount' => '2.5', 'currency' => 'XNO', 'transactionId' => 'order-2'])->send();
$more = $gateway->completePurchase(['amount' => '2.6', 'currency' => 'XNO', 'transactionId' => 'order-3'])->send();

$ok = $cheap->isPending() && $paid->isSuccessful() && $paid->getTransactionReference() === strtoupper($expected)
    && $other->isPending() && $more->isPending();
echo 'order-0 ', $cheap->getMessage(), ' | order-1 ', $paid->getMessage(), ' | order-2 ', $other->getMessage(), ' | order-3 ', $more->getMessage(), "\n";
echo $ok ? "E2E OK\n" : "E2E FAILED\n";
exit($ok ? 0 : 1);
