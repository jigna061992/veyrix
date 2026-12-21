<?php

namespace App\Services\Veyrix\Chain;

use kornrunner\Keccak;

/** Small ABI helpers for the few VeyrixCore / ERC20 calls and events Laravel reads. */
class ChainAbi
{
    // keccak256 of the event signatures (topic 0)
    public const EV_REGISTERED = '0x2fd8516b22c78b5c9c4c5398ce9155b0f8821e8a7a63a50b75c342865e00877d';
    // IdCreated(uint32,address,uint8,uint32,uint16,uint8,bool,uint256) — own tree, same-ID rebirth (2026-12-19)
    public const EV_ID_CREATED = '0xee807fdd1f578a51105202edd241a77060abb13d03d49916c049f4a0ce7223cd';
    // Reborn(uint32,address,uint8,uint16,uint256,uint32,uint16,uint8,bool) — the reborn ID is also placed in the
    // sponsor's / upline's tree (tree, treeCycle, place, direct), 40% to the original sponsor (2026-12-19)
    public const EV_REBORN = '0xc3716d82e24aacba1b0efc26e912f0001723b62814fd4701b3c00747d8cf5ddf';
    public const EV_PAYOUT = '0x9fb589c8b40df209afd916d92910808063034f2a7aa35d143d7866d576ebfb92';
    public const EV_REBIRTH_FUNDED = '0xcadd9f425800324fcbde283ab57c395c37a49113a376f1ee76f3a508d8703541';
    public const EV_ONE_STROKE_JOINED = '0x39c2ab03b822f6cabe3793221ea6846c6fb78b682f8519d31cb87013ed704d2d';
    public const EV_PERIOD_CLOSED = '0x8e2dc49ce8d7e27252f7ea31d45a782d2a66c5c04f302280bd51ff365c3f1572';
    public const EV_TRANSFER_FAILED = '0x1c43b9761b3fba5321ca8212bfc231945f668ccc0c446f333999eea9ce8fda81';
    public const EV_TRANSFER = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    // function selectors
    public const FN_MEMBERS = '0x08ae4b0c';       // members(address)
    public const FN_PRICE = '0x26a49e37';         // price(uint256)
    public const FN_ONE_STROKE_PRICE = '0x021f4b44';
    public const FN_UNPAID = '0xaa9c4de3';        // unpaid(address)
    public const FN_PENDING = '0xe20ccec3';       // pending()
    public const FN_WEEK_INDEX = '0x50b38cdb';
    public const FN_DAY_INDEX = '0x9646dec6';
    public const FN_COMPANY = '0x6904c94d';
    public const FN_MEMBER_COUNT = '0x11aee380';
    public const FN_TOTAL_UNPAID = '0x3cc38d5d';
    public const FN_TOTAL_FUNDS = '0x968ed600';
    public const FN_QUEUED = '0x16049ddf';
    public const FN_RESERVED_OPEN = '0xd359a0ea';
    public const FN_BALANCE_OF = '0x70a08231';    // balanceOf(address)

    public static function keccak(string $binary): string
    {
        return Keccak::hash($binary, 256);
    }

    /** 32-byte words of hex data (no 0x). */
    public static function words(string $hex): array
    {
        $hex = self::strip($hex);

        return $hex === '' ? [] : str_split($hex, 64);
    }

    public static function strip(string $hex): string
    {
        return str_starts_with($hex, '0x') ? substr($hex, 2) : $hex;
    }

    public static function addressWord(string $word): string
    {
        return '0x'.strtolower(substr(self::strip($word), -40));
    }

    /** uint word -> decimal string (any size). */
    public static function uint(string $word): string
    {
        $word = ltrim(self::strip($word), '0');

        return $word === '' ? '0' : gmp_strval(gmp_init($word, 16), 10);
    }

    public static function encodeAddress(string $address): string
    {
        return str_pad(strtolower(self::strip($address)), 64, '0', STR_PAD_LEFT);
    }

    public static function encodeUint($value): string
    {
        return str_pad(gmp_strval(gmp_init((string) $value, 10), 16), 64, '0', STR_PAD_LEFT);
    }

    /** token units (decimal string) -> USDT decimal string with 4 places. */
    public static function toAmount(string $units, int $decimals = 18): string
    {
        return bcdiv($units, bcpow('10', (string) $decimals), 4);
    }

    public static function isAddress(?string $a): bool
    {
        return is_string($a) && (bool) preg_match('/^0x[0-9a-fA-F]{40}$/', $a);
    }
}
