<?php

/**
 * Veyrix Slot Module — rules from Veyrix_Project_Report.pdf
 * (docs/veyrix-slot-module.md explains every rule and the assumptions taken
 * where the PDF is not explicit).
 *
 * Switch: VEYRIX_SLOTS_ENABLED=true in .env, after running
 * database/sql/2026_12_16_veyrix_slot_module.sql. While false, the old
 * Finex slot flow (/buy-robo, VaultAutomationService) keeps working unchanged.
 */

return [

    'enabled' => (bool) env('VEYRIX_SLOTS_ENABLED', false),

    // PDF §2 — Slot packages. Slot 16 = Open-End (future), not purchasable yet.
    'slots' => [
        1 => 10,
        2 => 20,
        3 => 40,
        4 => 80,
        5 => 150,
        6 => 300,
        7 => 600,
        8 => 1200,
        9 => 2500,
        10 => 5000,
        11 => 10000,
        12 => 20000,
        13 => 30000,
        14 => 40000,
        15 => 50000,
    ],
    'open_end_slot' => 16,

    // How slot payments are made:
    //   'demo'    — Mock USDT only. Every member has a Mock USDT wallet in the
    //               database (veyrix_mock_usdt_ledger), filled from a faucet.
    //               No blockchain call, no MetaMask, no real money. DEFAULT.
    //   'onchain' — real BEP20 transfer to receive_wallet, verified on-chain.
    //   'chain'   — the VeyrixCore contract (blockchain/veyrix-chain) takes the
    //               payment and pays every commission/pool itself. Laravel only
    //               reads its events (php artisan veyrix:chain-sync) and shows
    //               them. Members pay with MetaMask; Laravel holds no key.
    'payment_mode' => env('VEYRIX_PAYMENT_MODE', 'demo'),

    // 'chain' mode only. Addresses come from the deployment file written by
    // the Hardhat scripts (localhost: deploy-local.js, bscTestnet: deploy.js);
    // .env values override them. No private key is ever read here.
    'chain' => (static function () {
        $network = (string) env('VEYRIX_CHAIN_NETWORK', 'localhost');
        $file = storage_path('app/blockchain/'.($network === 'localhost' ? 'VeyrixCore.localhost.json' : 'VeyrixCore.json'));
        $d = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $chainId = (int) env('VEYRIX_CHAIN_ID', $d['chainId'] ?? ($network === 'localhost' ? 31337 : 97));

        return [
            'network' => $network,
            'deployment_file' => $file,
            'chain_id' => $chainId,
            'chain_name' => $network === 'localhost' ? 'Veyrix Local (Hardhat)' : 'BNB Smart Chain Testnet',
            'rpc_url' => (string) env('VEYRIX_CHAIN_RPC', $d['rpcUrl'] ?? 'http://127.0.0.1:8545'),
            // RPC the browser wallet uses (MetaMask "add network")
            'wallet_rpc_url' => (string) env('VEYRIX_CHAIN_WALLET_RPC', env('VEYRIX_CHAIN_RPC', $d['rpcUrl'] ?? 'http://127.0.0.1:8545')),
            'native_symbol' => $network === 'localhost' ? 'ETH' : 'tBNB',
            'core_address' => strtolower((string) env('VEYRIX_CORE_ADDRESS', $d['address'] ?? '')),
            'usdt_address' => strtolower((string) env('VEYRIX_CHAIN_USDT_ADDRESS', $d['usdt'] ?? '')),
            'usdt_decimals' => (int) ($d['usdtDecimals'] ?? 18),
            'company_address' => strtolower((string) env('VEYRIX_COMPANY_ADDRESS', $d['company'] ?? '')),
            // Root User: a normal member registered under the Company (separate wallet).
            // Only used to name that member "Root User" when it joins.
            'root_user_address' => strtolower((string) env('VEYRIX_ROOT_USER_ADDRESS', '')),
            'deploy_block' => (int) ($d['deployBlock'] ?? 0),
            'deploy_block_hash' => (string) ($d['deployBlockHash'] ?? ''),
            // blocks to wait before reading (0 on the local node)
            'confirmations' => (int) env('VEYRIX_CHAIN_CONFIRMATIONS', $network === 'localhost' ? 0 : 3),
            'blocks_per_request' => (int) env('VEYRIX_CHAIN_BLOCKS_PER_REQUEST', 2000),
            'explorer_tx_url' => $network === 'localhost' ? '' : 'https://testnet.bscscan.com/tx/',
            // Mock USDT faucet() limit (MockUSDT.sol)
            'faucet_max' => 10000,
            'sign_in_ttl_seconds' => 300,
        ];
    })(),

    'mock_usdt' => [
        'symbol' => 'USDT (Mock)',
        // Same limit as MockUSDT.sol faucet(): max 10,000 per request.
        'faucet_max_per_request' => 10000,
        'faucet_default_amount' => 1000,
    ],

    // 'onchain' mode only: buyer pays the full slot price in USDT (BEP20) to
    // this wallet; Laravel verifies the Transfer, then distributes commissions
    // to the members' income wallet (ewallet_logs).
    'receive_wallet' => env('VEYRIX_RECEIVE_WALLET', env('DEPOSIT_WALLET', '0x4d02Eda4EE50E55D97974D0C7b8647Ea9853B0aE')),

    // PDF §3 — every member's OWN tree per slot (client decision 2026-12-19):
    // own directs (+ spillover when a sponsor lacks the slot), 2 under each,
    // 4 levels (30 places), left -> right. The 40% direct ALWAYS goes to the
    // buyer's original sponsor (also on spillover); the level % of the place
    // ONLY to the tree owner (places above get nothing; on spillover that is
    // the nearest upline with the slot). At 30/30 the same ID is reborn: its own
    // tree fills again from Level 1 and the rebirth is placed in the sponsor's
    // (else the nearest upline's) tree like a purchase.
    'tree' => [
        'width' => 2,
        'depth' => 4,
    ],

    // PDF §4 — commission on every slot purchase AND every rebirth.
    'direct_percent' => 40,
    'level_percents' => [
        1 => 2.5,
        2 => 5,
        3 => 10,
        4 => 20,
    ],

    // PDF §5 — Rebirth: the 20% Level-4 commission of the LAST 5 IDs of
    // Level 4 (16 positions -> positions 12..16 = tree places 26..30) funds a
    // new slot of the same value (5 x 20% = 100%). Positions 1..11 pay cash.
    // 30th place completes the tree -> the same ID is reborn (own tree empty again,
    // 31st direct goes there) and is placed in the sponsor's / upline's tree:
    // 40% to the original sponsor + the level % of that place to the tree owner.
    'rebirth' => [
        'enabled' => true,
        'level' => 4,
        'from_position' => 12,
    ],

    // ewallet_logs.earning_type values used by this module (1–12 are the old Finex types)
    'earning_types' => [
        'direct' => 13,        // Veyrix Direct Commission (40%)
        'level' => 14,         // Veyrix Level Commission (2.5 / 5 / 10 / 20%)
        'salary' => 15,        // Weekly Salary (Royalty)
        'one_stroke' => 16,    // One Stroke Reward (daily)
        'weekly_reward' => 17, // Weekly Reward (top 3 by directs)
        'lottery' => 18,       // Weekly Lottery
    ],

    // ------------------------------------------------------------------
    // Income modules (docs/veyrix-income-modules.md)
    // Weekly business = value of every ID (paid + rebirth) created Monday
    // 00:00 → Sunday 23:59:59. A "direct" = a direct referral who has
    // activated at least one Veyrix slot.
    // ------------------------------------------------------------------

    // PDF §7 — Weekly Salary (Royalty): 4 stages, each its own 1% pool of the
    // weekly business, shared equally by the members in that stage. Stages are
    // cumulative (100 directs = share of all 4 pools). Max 16 weekly payouts
    // per stage per member.
    'salary' => [
        'pool_percent' => 1,
        'max_weeks' => 16,
        'stages' => [1 => 10, 2 => 30, 3 => 60, 4 => 100], // stage => total directs needed
    ],

    // PDF §6 — One Stroke Reward: activate Slots 1–7 together in one purchase.
    // Daily pool = 2.5% of that day's company turnover, shared equally by the
    // qualified members, until each has earned 2x the One Stroke amount.
    'one_stroke' => [
        'slots' => [1, 2, 3, 4, 5, 6, 7],
        'pool_percent' => 2.5,
        'cap_multiplier' => 2,
    ],

    // PDF §8 — Weekly Reward: NOT random. Members with at least 2 directs are
    // ranked by direct count; most directs = 1st (1%), next 2nd (0.6%), next
    // 3rd (0.4%) of the weekly business. Tie: who reached the count first.
    'weekly_reward' => [
        'min_directs' => 2,
        'ranks' => [1 => 1, 2 => 0.6, 3 => 0.4],
    ],

    // PDF §9 — Weekly Lottery: members with both the $10 (Slot 1) and $20
    // (Slot 2) slots enter; 1 random winner takes the whole 1% pool.
    'lottery' => [
        'required_slots' => [1, 2],
        'pool_percent' => 1,
    ],

    // PDF §11 — Withdrawal: 5% deduction ($100 -> $95). Demo mode pays the
    // net amount into the member's Mock USDT wallet.
    'withdrawal' => [
        'fee_percent' => 5,
        'min_amount' => 10,
    ],
];
