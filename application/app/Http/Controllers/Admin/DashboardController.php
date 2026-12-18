<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Veyrix\VeyrixAdminReportService;

/**
 * Admin dashboard — Veyrix figures (members, slot business, income, pools,
 * withdrawals). Detailed pages live in VeyrixAdminController.
 */
class DashboardController extends Controller
{
    public function index(VeyrixAdminReportService $reports)
    {
        $title = 'Dashboard';
        $o = $reports->overview();
        $inc = $o->income;

        return view('admin.dashboard', [
            'title' => $title,
            'today_member' => $o->members_today,
            'today_a_member' => $o->active_today,
            'total_member' => $o->members,
            'total_a_member' => $o->active,
            'today_business' => $o->business_today,
            'weekly_business' => $o->business_week,
            'monthly_business' => $o->business_month,
            'total_business' => $o->business_total,
            'generate_bonus' => $o->income_total,
            'refer_bonus' => $inc['direct'] ?? 0,
            'level_bonus' => $inc['level'] ?? 0,
            'reward_salary_bonus' => $inc['salary'] ?? 0,
            'pool_bonus' => ($inc['salary'] ?? 0) + ($inc['one_stroke'] ?? 0) + ($inc['weekly_reward'] ?? 0) + ($inc['lottery'] ?? 0),
            'success_w' => $o->withdrawn,
            't_success_w' => $o->withdrawals_today,
            'business_chart' => $reports->dailyBusiness(7),
            'vx_pools' => (object) [
                'salary' => $inc['salary'] ?? 0,
                'one_stroke' => $inc['one_stroke'] ?? 0,
                'weekly_reward' => $inc['weekly_reward'] ?? 0,
                'lottery' => $inc['lottery'] ?? 0,
                'company' => $o->company->total,
            ],
            'vx_winners' => $reports->rewardWinners(),
        ]);
    }
}
