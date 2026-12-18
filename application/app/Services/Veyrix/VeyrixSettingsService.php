<?php

namespace App\Services\Veyrix;

use App\Models\VeyrixSetting;
use RuntimeException;

/**
 * Admin "Commission Settings": a fixed list of config/veyrix.php values the
 * admin may change. Saved values live in veyrix_settings and are applied over
 * the config on every request (AppServiceProvider::boot). Slot prices, tree
 * size and rebirth positions are NOT editable — changing them would break
 * trees that already exist.
 */
class VeyrixSettingsService
{
    /** key (dot path under config('veyrix')) => [label, group, type, min, max] */
    public const FIELDS = [
        'direct_percent' => ['Direct Commission', 'Slot commission', 'percent', 0, 100],
        'level_percents.1' => ['Level 1', 'Slot commission', 'percent', 0, 100],
        'level_percents.2' => ['Level 2', 'Slot commission', 'percent', 0, 100],
        'level_percents.3' => ['Level 3', 'Slot commission', 'percent', 0, 100],
        'level_percents.4' => ['Level 4', 'Slot commission', 'percent', 0, 100],

        'salary.pool_percent' => ['Pool per stage', 'Weekly Salary', 'percent', 0, 20],
        'salary.max_weeks' => ['Max weeks per stage', 'Weekly Salary', 'int', 1, 520],
        'salary.stages.1' => ['Stage 1 directs', 'Weekly Salary', 'int', 1, 100000],
        'salary.stages.2' => ['Stage 2 directs', 'Weekly Salary', 'int', 1, 100000],
        'salary.stages.3' => ['Stage 3 directs', 'Weekly Salary', 'int', 1, 100000],
        'salary.stages.4' => ['Stage 4 directs', 'Weekly Salary', 'int', 1, 100000],

        'one_stroke.pool_percent' => ['Daily pool', 'One Stroke', 'percent', 0, 20],
        'one_stroke.cap_multiplier' => ['Cap (x of amount)', 'One Stroke', 'number', 1, 100],

        'weekly_reward.min_directs' => ['Min directs', 'Weekly Reward', 'int', 0, 100000],
        'weekly_reward.ranks.1' => ['1st winner', 'Weekly Reward', 'percent', 0, 20],
        'weekly_reward.ranks.2' => ['2nd winner', 'Weekly Reward', 'percent', 0, 20],
        'weekly_reward.ranks.3' => ['3rd winner', 'Weekly Reward', 'percent', 0, 20],

        'lottery.pool_percent' => ['Pool', 'Weekly Lottery', 'percent', 0, 20],

        'withdrawal.fee_percent' => ['Deduction', 'Withdrawal', 'percent', 0, 50],
        'withdrawal.min_amount' => ['Minimum amount ($)', 'Withdrawal', 'number', 0, 1000000],

        'mock_usdt.faucet_max_per_request' => ['Faucet max per click', 'Demo (Mock USDT)', 'number', 1, 1000000],
    ];

    /** Applies saved overrides to config('veyrix.*'). Silent when the table is missing. */
    public function apply(): void
    {
        // Chain mode: the VeyrixCore contract has fixed percentages and no admin.
        // Saved overrides would only make the panel show numbers the contract
        // does not use, so the config/veyrix.php values (= the contract's) stay.
        if (config('veyrix.payment_mode') === 'chain') {
            return;
        }

        try {
            $rows = VeyrixSetting::pluck('value', 'key');
        } catch (\Throwable $e) {
            return;
        }

        foreach ($rows as $key => $json) {
            if (!isset(self::FIELDS[$key])) {
                continue;
            }
            $value = json_decode((string) $json, true);
            if (is_numeric($value)) {
                config(['veyrix.'.$key => $this->cast($key, $value)]);
            }
        }
    }

    /** group => [ [key, label, type, value, default, changed] ] */
    public function grouped(): array
    {
        $saved = [];
        try {
            $saved = VeyrixSetting::pluck('value', 'key')->all();
        } catch (\Throwable $e) {
        }

        $defaults = require config_path('veyrix.php');
        $out = [];
        foreach (self::FIELDS as $key => [$label, $group, $type, $min, $max]) {
            $out[$group][] = (object) [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'min' => $min,
                'max' => $max,
                'value' => config('veyrix.'.$key),
                'default' => data_get($defaults, $key),
                'changed' => array_key_exists($key, $saved),
            ];
        }

        return $out;
    }

    /**
     * Validates and saves the submitted values. Only values that differ from
     * the file default are stored; a value equal to the default removes the
     * override. Returns the list of changed keys "key: old -> new".
     */
    public function save(array $input, ?int $adminId): array
    {
        $defaults = require config_path('veyrix.php');
        $new = [];
        foreach (self::FIELDS as $key => [$label, $group, $type, $min, $max]) {
            $field = str_replace('.', '__', $key);
            if (!array_key_exists($field, $input) || $input[$field] === '' || $input[$field] === null) {
                continue;
            }
            if (!is_numeric($input[$field])) {
                throw new RuntimeException($group.' — '.$label.': enter a number.');
            }
            $value = $this->cast($key, $input[$field]);
            if ($value < $min || $value > $max) {
                throw new RuntimeException($group.' — '.$label.': must be between '.$min.' and '.$max.'.');
            }
            $new[$key] = $value;
        }

        // Cross-field rules
        $get = fn ($k) => $new[$k] ?? config('veyrix.'.$k);
        $slotTotal = $get('direct_percent') + $get('level_percents.1') + $get('level_percents.2') + $get('level_percents.3') + $get('level_percents.4');
        if ($slotTotal > 100) {
            throw new RuntimeException('Direct + Level 1–4 add up to '.$slotTotal.'% — it cannot be more than 100%.');
        }
        $prev = 0;
        for ($s = 1; $s <= 4; $s++) {
            $v = (int) $get('salary.stages.'.$s);
            if ($v <= $prev) {
                throw new RuntimeException('Weekly Salary stages must go up: Stage '.$s.' needs more directs than Stage '.($s - 1).'.');
            }
            $prev = $v;
        }

        $changes = [];
        foreach ($new as $key => $value) {
            $old = config('veyrix.'.$key);
            $default = data_get($defaults, $key);
            if ((string) $old !== (string) $value) {
                $changes[] = $key.': '.$old.' → '.$value;
            }
            if ((string) $default === (string) $value) {
                VeyrixSetting::where('key', $key)->delete();
            } else {
                VeyrixSetting::updateOrCreate(['key' => $key], ['value' => json_encode($value), 'updated_by' => $adminId]);
            }
            config(['veyrix.'.$key => $value]);
        }

        return $changes;
    }

    public function resetAll(): void
    {
        VeyrixSetting::query()->delete();
    }

    protected function cast(string $key, $value)
    {
        $type = self::FIELDS[$key][2] ?? 'number';

        return $type === 'int' ? (int) $value : round((float) $value, 4);
    }
}
