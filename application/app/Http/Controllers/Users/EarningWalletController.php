<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\EarningWallet;
use App\Models\User;

/**
 * Income ledger (ewallet_logs) helpers used by the Veyrix services:
 * VeyrixSlotService / VeyrixPoolService credit income, VeyrixWithdrawalService
 * reads the balance and debits withdrawals. txn_type 1 = credit, 2 = debit.
 * The old Finex earning / potential wallet pages were removed (backup:
 * veyrix-file-backups/removed-old-modules-2026-12-16).
 */
class EarningWalletController extends Controller
{
    public function getcraditdebitsum($member_id, $txn_type)
    {
        $total = EarningWallet::where('member_id', $member_id)->where('txn_type', $txn_type)->sum('amount');

        return $total == null ? 0 : $total;
    }

    public function getTotalEarningSum($member_id)
    {
        $total = EarningWallet::where('member_id', '=', $member_id)->where('txn_type', '=', 1)->where('earning_type', '>', 0)->sum('amount');

        return $total == null ? 0 : $total;
    }

    public function getearningsum($member_id, $log_type)
    {
        $total = EarningWallet::where('member_id', $member_id)->where('txn_type', 1)->where('earning_type', $log_type)->sum('amount');

        return $total == null ? 0 : $total;
    }

    public function getearningbalance($member_id)
    {
        $cradit = self::getcraditdebitsum($member_id, 1);
        $debit = self::getcraditdebitsum($member_id, 2);

        return formatdecimal($cradit - $debit, 4);
    }

    public function addearningwalletlog($member_id, $txn_type, $earning_type, $description, $amount, $coin_rate, $coin_amount, $created_at)
    {
        $gross_amount = $amount;
        $net_amount = $amount;
        $system_charge = ($txn_type == 1 || $txn_type == 3) ? 0 : $amount;

        if ($gross_amount > 0) {
            $object = new EarningWallet;
            $object->member_id = $member_id;
            $object->txn_type = $txn_type;
            $object->earning_type = $earning_type;
            $object->description = $description;
            $object->gross_amount = formatdecimal($gross_amount, 4);
            $object->admin_charge = formatdecimal(0, 4);
            $object->system_charge = formatdecimal($system_charge, 4);
            $object->amount = formatdecimal($net_amount, 4);
            $object->coin_rate = formatdecimal($coin_rate, 8);
            $object->coin_amount = formatdecimal($coin_amount, 8);
            $object->created_at = $created_at;
            $object->save();

            if ($txn_type == 1) {
                $member = User::find($member_id);
                $member->total_earning += $net_amount;
                if ($earning_type <= 2) {
                    $member->total_return += $net_amount;
                }
                $member->save();
            }

            return $object;
        }
    }
}
