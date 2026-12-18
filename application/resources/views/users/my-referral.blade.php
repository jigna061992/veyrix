@extends('users.master')
@section('extra')
<style>
    .form-check {
        margin-bottom: -0.5rem;
    }

    @media (min-width: 992px) {
        .col-lg-2 {
            flex: 0 0 auto;
            width: 20%;
        }
    }

    /* Compact single-row filter (was 3 full-width bordered cards, stacking
       tall on mobile) — a small pill group instead, same radios/behavior. */
    .fx-filter-group {
        display: flex;
        gap: 0.5rem;
        flex-wrap: wrap;
    }
    .fx-filter-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.45rem 0.9rem;
        border-radius: 999px;
        border: 1px solid var(--gt-border-light, rgba(30,107,255,.45));
        background: var(--gt-bg-elevated, #061a5c);
        color: var(--gt-text, #eaf2ff);
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
        margin: 0;
        transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }
    .fx-filter-pill input[type="radio"] {
        accent-color: #4d9bff;
        margin: 0;
    }
    .fx-filter-pill:has(input:checked),
    .fx-filter-pill.fx-filter-pill-checked {
        background: linear-gradient(120deg, #1e6bff, #19c8ff);
        border-color: transparent;
        color: #ffffff;
    }
</style>
@endsection
@section('content')
<div class="pc-container">
    <div class="pc-content">
        <!-- [ breadcrumb ] start -->
        <div class="page-header">
            <div class="page-block">
                <div class="row align-items-center">
                    <div class="col-md-12">
                        <ul class="breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ URL::to('/') }}/dashboard">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="javascript:">Referrals & Downline</a></li>
                            <li class="breadcrumb-item" aria-current="page">{{ $page_titel }}</li>
                        </ul>
                    </div>
                    <div class="col-md-12">
                        <div class="page-header-title">
                            <h2 class="mb-0">{{ $page_titel }}</h2>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- [ breadcrumb ] end -->

        <div class="row">
            <!-- [ form-element ] start -->
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <h5>My Referrals List</h5>
                    </div>
                    <div class="card-body table-border-style">
                        
                        <form>
                            <div class="fx-filter-group mb-3">
                                <label class="fx-filter-pill">
                                    <input type="radio" name="paid_search" id="alluser" value="" checked onclick="oTable.draw();">
                                    <span>All User</span>
                                </label>
                                <label class="fx-filter-pill">
                                    <input type="radio" name="paid_search" id="paiduser" value="1" onclick="oTable.draw();">
                                    <span>Active User</span>
                                </label>
                                <label class="fx-filter-pill">
                                    <input type="radio" name="paid_search" id="unpaiduser" value="0" onclick="oTable.draw();">
                                    <span>Inactive User</span>
                                </label>
                            </div>
                        </form>
                        
                        <div class="table-responsive">
                            <table class="table" id="tableList">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>System ID</th>
                                        <th>User Name</th>
                                        <th>Activation On</th>
                                        <th>Total Topup</th>
                                        <th>Status</th>
                                        <th>Registered Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div> 
        </div>
    </div>
</div>
@endsection
@section('jscontent')
<script src="{{ URL::to('/') }}/assets/js/users/my-referral.0.4.js?v=4"></script>
<script>
jQuery(function ($) {
    // CSS :has() drives the active pill styling on modern browsers; this is
    // just a fallback for older ones that don't support it yet.
    function syncFilterPills() {
        $('.fx-filter-pill').removeClass('fx-filter-pill-checked');
        $('.fx-filter-pill input:checked').closest('.fx-filter-pill').addClass('fx-filter-pill-checked');
    }
    $('.fx-filter-pill input[type="radio"]').on('change', syncFilterPills);
    syncFilterPills();
});
</script>
@endsection
