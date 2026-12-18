<?php

namespace App\Services\Veyrix\Chain;

use Elliptic\EC;

/**
 * Wallet sign-in: checks that a personal_sign (EIP-191) signature was made
 * by the wallet's own key. Only the public address is recovered; no key is
 * stored or needed on the server.
 */
class WalletSignature
{
    public static function recover(string $message, string $signature): ?string
    {
        $sig = ChainAbi::strip(trim($signature));
        if (!preg_match('/^[0-9a-fA-F]{130}$/', $sig)) {
            return null;
        }

        $prefixed = "\x19Ethereum Signed Message:\n".strlen($message).$message;
        $hash = ChainAbi::keccak($prefixed);

        $r = substr($sig, 0, 64);
        $s = substr($sig, 64, 64);
        $v = hexdec(substr($sig, 128, 2));
        if ($v >= 27) {
            $v -= 27;
        }
        if ($v !== 0 && $v !== 1) {
            return null;
        }

        try {
            $ec = new EC('secp256k1');
            $pub = $ec->recoverPubKey($hash, ['r' => $r, 's' => $s], $v);
            $pubHex = $pub->encode('hex'); // 04 + x + y
            $address = '0x'.substr(ChainAbi::keccak(hex2bin(substr($pubHex, 2))), 24);

            return strtolower($address);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function verify(string $message, string $signature, string $wallet): bool
    {
        $recovered = self::recover($message, $signature);

        return $recovered !== null && $recovered === strtolower(trim($wallet));
    }
}
