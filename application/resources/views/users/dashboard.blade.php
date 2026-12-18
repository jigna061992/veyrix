@php
    use Illuminate\Support\Facades\Auth;
    $user = Auth::user();
    $walletFull = $user->username ?: ($user->wallet_addr ?? '');
    $walletShort = $walletFull ? obscureAddress($walletFull) : '—';
    $hasRealName = trim(($user->firstname ?? '').' '.($user->lastname ?? '')) !== '';
    $displayName = $hasRealName ? trim(($user->firstname ?? '').' '.($user->lastname ?? '')) : $walletShort;
    $referralLink = URL::to('/').'/sign-up?ref='.urlencode($walletFull);
    $avatarUrl = URL::to('/').'/assets/images/user/avatar-1.jpg';
@endphp
@extends('users.master')
@section('extra')
<style>
    /* Dashboard refresh: compact dark surfaces, coloured icon glows, and
       phone-first spacing inspired by the supplied mobile references. */
    .fx-dashboard-intro {
        display: flex;
        align-items: center;
        justify-content: flex-start;
        gap: 1rem;
        padding: .9rem 1rem;
        margin-bottom: 1rem;
        position: relative;
        border: 1px solid rgba(150, 87, 255, 0.52);
        border-radius: 24px;
        background: radial-gradient(circle at 0 0, rgba(158, 83, 255, .22), transparent 42%), linear-gradient(135deg, #21103f, #0d0a1b 72%);
        box-shadow: 0 14px 32px rgba(0, 0, 0, .32), inset 0 1px 0 rgba(255, 255, 255, .04);
    }
    .fx-dashboard-user { display: flex; align-items: center; gap: .9rem; min-width: 0; padding-right: 5.5rem; }
    .fx-dashboard-avatar {
        width: 52px; height: 52px; border-radius: 50%; display: grid; place-items: center;
        flex: 0 0 auto; color: #fff; font-size: 1.2rem; font-weight: 800;
        background: linear-gradient(145deg, #b35af5, #8742df);
        border: 2px solid rgba(255,255,255,.2); box-shadow: 0 0 24px rgba(175, 82, 255, .54);
    }
    .fx-dashboard-name-row { display: flex; align-items: center; gap: .4rem; min-width: 0; }
    .fx-dashboard-name { color: #fff; font-weight: 800; font-size: 1.04rem; line-height: 1.2; }
    .fx-dashboard-name-row .fx-id-copy { width: 23px; height: 23px; padding: 0; flex-shrink: 0; border: 1px solid rgba(199, 157, 255, .35); border-radius: 7px; background: rgba(139, 63, 214, .2); color: #cdb5ff; font-size: .78rem; line-height: 1; }
    .fx-dashboard-id { display: inline-flex; align-items: center; gap: .3rem; color: #aaa1be; font-size: .73rem; margin-top: .16rem; }
    .fx-status { position: absolute; top: .8rem; right: .9rem; display: inline-flex; align-items: center; gap: .3rem; padding: .25rem .55rem; border: 1px solid rgba(85, 224, 171, .55); border-radius: 999px; background: rgba(13, 10, 27, .55); color: #70e8bd; font-size: .67rem; font-weight: 800; letter-spacing: .04em; }
    .fx-status::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: #63dfad; box-shadow: 0 0 10px #63dfad; }
    .fx-section-heading { display: flex; align-items: center; gap: .7rem; color: #b7bfd2; font-size: .86rem; font-weight: 800; letter-spacing: .11em; text-transform: uppercase; margin: 1.45rem 0 .95rem; }
    .fx-section-heading::before { content: ''; width: 26px; height: 4px; border-radius: 99px; background: linear-gradient(90deg, #8862ff, #df5aff); box-shadow: 0 0 12px rgba(193, 89, 255, .8); }
    .fx-section-heading::after { content: ''; height: 1px; flex: 1; background: linear-gradient(90deg, rgba(139, 63, 214, .6), transparent); }
    .fx-stat-card {
        border-radius: 16px;
        border: 1px solid var(--gt-card-border, #2e2920);
        background: linear-gradient(150deg, #12121b, #0e0e16 70%);
        height: 100%;
        position: relative;
        overflow: hidden;
        transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .fx-stat-card:hover {
        transform: translateY(-3px);
        border-color: rgba(176, 135, 242, 0.5);
        box-shadow: 0 10px 24px rgba(0, 0, 0, 0.4), 0 0 0 1px rgba(176, 135, 242, 0.15);
    }
    .fx-stat-card .card-body { padding: 1.15rem 1.2rem 1.3rem; }
    .fx-stat-card::after {
        content: "";
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 3px;
    }
    .fx-stat-card.accent-violet::after { background: linear-gradient(90deg, #8b3fd6, transparent); }
    .fx-stat-card.accent-pink::after { background: linear-gradient(90deg, #e84fc9, transparent); }
    .fx-stat-card.accent-blue::after { background: linear-gradient(90deg, #4dabf7, transparent); }
    .fx-stat-card.accent-teal::after { background: linear-gradient(90deg, #22d3ee, transparent); }
    .fx-stat-card .fx-label {
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--gt-text-muted, #9c9488);
        margin-bottom: 0.35rem;
    }
    .fx-stat-card .fx-value {
        font-size: 1.35rem;
        font-weight: 800;
        color: var(--gt-heading, #ece5f7);
        margin: 0;
    }
    .fx-stat-card .fx-value.text-plain { color: var(--gt-heading, #ece5f7); }
    .fx-stat-card .fx-value.text-gold {
        color: #ffffff;
        text-shadow: 0 0 14px rgba(139, 63, 214, 0.55);
    }
    .fx-icon-badge {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        margin-bottom: 0.7rem;
        box-shadow: 0 0 22px currentColor;
    }
    .accent-violet .fx-icon-badge { background: rgba(139, 63, 214, 0.16); color: #8b3fd6; }
    .accent-pink .fx-icon-badge { background: rgba(232, 79, 201, 0.16); color: #e84fc9; }
    .accent-blue .fx-icon-badge { background: rgba(77, 171, 247, 0.16); color: #4dabf7; }
    .accent-teal .fx-icon-badge { background: rgba(34, 211, 238, 0.16); color: #22d3ee; }
    .fx-hero {
        background: linear-gradient(120deg, #4a2f7a 0%, #8b3fd6 50%, #e84fc9 100%);
        border-radius: 14px;
        padding: 0.85rem 1.25rem;
        color: #ffffff;
        margin-bottom: 1.25rem;
        position: relative;
        overflow: hidden;
        box-shadow: 0 8px 28px rgba(139, 63, 214, 0.35);
    }
    /* The welcome panel belongs above the account summary; the legacy copy
       immediately after it is hidden while preserving existing markup. */
    .fx-dashboard-intro + .fx-hero { display: none; }
    .fx-hero h2 {
        margin: 0;
        font-size: 1.2rem;
        font-weight: 800;
        color: #ffffff;
        text-shadow: 0 2px 12px rgba(0, 0, 0, 0.25);
    }
    .fx-hero-ticker {
        margin-top: 0.3rem;
        overflow: hidden;
        white-space: nowrap;
        -webkit-mask-image: linear-gradient(90deg, transparent, #000 8%, #000 92%, transparent);
        mask-image: linear-gradient(90deg, transparent, #000 8%, #000 92%, transparent);
    }
    .fx-hero-ticker-track {
        display: inline-flex;
        width: max-content;
        animation: fx-hero-scroll 16s linear infinite;
    }
    .fx-hero-ticker-track span {
        padding-right: 3rem;
        font-size: 0.85rem;
        font-weight: 500;
        opacity: 0.92;
        white-space: nowrap;
    }
    @keyframes fx-hero-scroll {
        0% { transform: translateX(0); }
        100% { transform: translateX(-50%); }
    }
    @media (prefers-reduced-motion: reduce) {
        .fx-hero-ticker-track { animation: none; }
        .fx-hero-ticker { white-space: normal; }
        .fx-hero-ticker-track span:nth-child(2) { display: none; }
    }
    .fx-hero::before {
        content: "";
        position: absolute;
        inset: 0;
        background: radial-gradient(circle at 85% 20%, rgba(255, 255, 255, 0.35), transparent 55%);
        pointer-events: none;
    }
    .fx-hero::after {
        content: "";
        position: absolute;
        inset: 0;
        left: -60%;
        width: 35%;
        background: linear-gradient(120deg, transparent, rgba(255, 255, 255, 0.35), transparent);
        transform: skewX(-20deg);
        animation: vx-shine 5s ease-in-out infinite;
        pointer-events: none;
    }
    @media (prefers-reduced-motion: reduce) {
        .fx-hero::after { animation: none; display: none; }
    }

    .fx-referral-card {
        border-radius: 14px;
        border: 1px solid var(--gt-card-border, #2e2920);
        background: var(--gt-card-bg, #1a1610);
        height: 100%;
        transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .fx-referral-card:hover {
        transform: translateY(-3px);
        border-color: rgba(176, 135, 242, 0.5);
        box-shadow: 0 10px 24px rgba(0, 0, 0, 0.35), 0 0 0 1px rgba(176, 135, 242, 0.15);
    }
    .fx-avatar {
        width: 52px;
        height: 52px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid rgba(139, 63, 214, 0.55);
        box-shadow: 0 0 18px rgba(139, 63, 214, 0.25);
    }

    /* Compact "field" pattern — replaces the old stacked
       label-line / description-paragraph / copy-row layout (3-4 rows tall)
       with ONE row: a two-line label+value on the left, a circular icon
       copy button on the right. Used for Wallet Address, Referral Link and
       Vault Address everywhere on this page. */
    .fx-field {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        background: rgba(0, 0, 0, 0.28);
        border: 1px solid var(--gt-border, #2e2920);
        border-radius: 12px;
        padding: 0.5rem 0.5rem 0.5rem 0.75rem;
    }
    .fx-field-text { flex: 1; min-width: 0; }
    /* Wallet card: live USDT balance and how it was reached */
    .fx-wal-avail { color: #22d3ee; font-weight: 800; }
    .fx-wal { margin-top: .8rem; }
    .fx-wal-flow { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .6rem; }
    .fx-wal-item { display: flex; flex-direction: column; gap: .15rem; padding: .7rem .85rem; border-radius: 12px; background: rgba(0, 0, 0, 0.28); border: 1px solid var(--gt-border, #2e2920); min-width: 0; }
    .fx-wal-label { font-size: .68rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--gt-text-muted, #9c9488); }
    .fx-wal-item b { font-size: 1.3rem; font-weight: 800; line-height: 1.2; color: #ffffff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .fx-wal-item small { font-size: .72rem; color: var(--gt-text-muted, #9c9488); }
    .fx-wal-item.is-neg b { color: #f87171; }
    .fx-wal-item.is-pos b { color: #34d399; }
    .fx-wal-item.is-total { border-color: rgba(34, 211, 238, .6); background: rgba(34, 211, 238, .08); }
    .fx-wal-item.is-total b { color: #22d3ee; font-size: 1.5rem; }
    .fx-wal-foot { display: flex; align-items: center; justify-content: space-between; gap: .6rem; margin-top: .55rem; font-size: .78rem; color: var(--gt-text-muted, #9c9488); }
    .fx-wal-foot.is-error span { color: #f87171; }
    .fx-wal-refresh { border: 1px solid rgba(34, 211, 238, .5); background: rgba(34, 211, 238, .08); color: #22d3ee; border-radius: 999px; padding: .2rem .7rem; font-size: .75rem; font-weight: 600; cursor: pointer; }
    .fx-wal-refresh:disabled { opacity: .5; cursor: default; }
    @media (max-width: 767.98px) {
        .fx-wal-flow { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .fx-wal-item b { font-size: 1.1rem; }
        .fx-wal-item.is-total b { font-size: 1.25rem; }
    }
    .fx-field-label {
        display: block;
        font-size: 0.62rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--gt-text-muted, #9c9488);
        margin-bottom: 1px;
    }
    .fx-field-value, .fx-mono {
        display: block;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.85rem;
        font-weight: 600;
        color: var(--gt-heading, #f6efdd);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .fx-copy-btn {
        flex-shrink: 0;
        width: 34px;
        height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: none;
        border-radius: 9px;
        background: linear-gradient(120deg, #8b3fd6, #e84fc9);
        color: #ffffff;
        font-size: 1rem;
        cursor: pointer;
        transition: opacity 0.15s ease, transform 0.15s ease;
    }
    .fx-copy-btn:hover { opacity: 0.88; transform: translateY(-1px); }
    .fx-copy-btn:disabled { opacity: 0.35; cursor: not-allowed; transform: none; }
    .fx-copy-btn i { margin: 0; }

    /* Card header — icon badge + title + short one-line subtitle, replaces
       the old title + separate multi-line description paragraph. */
    .fx-info-head {
        display: flex;
        align-items: flex-start;
        gap: 0.65rem;
        margin-bottom: 0.75rem;
    }
    .fx-info-icon {
        flex-shrink: 0;
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        background: rgba(139, 63, 214, 0.18);
        color: #c9a4f7;
    }
    .fx-info-title {
        font-weight: 700;
        font-size: 0.95rem;
        color: var(--gt-heading, #f6efdd);
        display: flex;
        align-items: center;
        gap: 0.4rem;
        line-height: 1.3;
    }
    .fx-info-sub {
        font-size: 0.72rem;
        color: var(--gt-text-muted, #9c9488);
        margin-top: 1px;
    }
    /* Compact copy icon for a stat card value (e.g. "Invited By") — same
       .fx-copy-btn click handler, just sized to sit inline next to text
       instead of the full pill button used on the referral/vault rows. */
    .fx-copy-btn-mini {
        padding: 0.15rem 0.4rem;
        font-size: 0.85rem;
        line-height: 1;
    }
    .fx-copy-btn-mini i { margin: 0; }
    .fx-card-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--gt-heading, #f6efdd);
        margin-bottom: 0.85rem;
    }
    .fx-muted {
        color: var(--gt-text-muted, #9c9488);
        font-size: 0.8rem;
        margin-bottom: 0.35rem;
    }
    .fx-desc {
        color: var(--gt-text-muted, #9c9488);
        font-size: 0.72rem;
        line-height: 1.4;
    }
    .fx-card-title .badge.bg-success,
    .fx-info-title .badge.bg-success {
        animation: mf-pulse-success 2.4s ease-out infinite;
        font-size: 0.62rem;
        vertical-align: 1px;
    }
    /* Referral / Personal Vault / Profile cards — a bit less card-body
       padding on phones so they hug the (now much shorter) content. */
    @media (max-width: 575.98px) {
        .fx-dashboard-intro { padding: 1rem; border-radius: 20px; }
        .fx-referral-card .card-body {
            padding: 0.9rem 1rem;
        }
        /* Stat cards (System ID, Invited By, Direct Referral, etc.) were
           sized for desktop — shrink the padding/icon/value so 2-per-row
           on a phone doesn't look oversized. */
        .fx-stat-card .card-body { padding: 0.75rem 0.8rem 0.85rem; }
        .fx-stat-card .fx-icon-badge { width: 30px; height: 30px; font-size: 0.95rem; margin-bottom: 0.45rem; }
        .fx-stat-card .fx-label { font-size: 0.66rem; margin-bottom: 0.2rem; }
        .fx-stat-card .fx-value { font-size: 1.05rem; }
    }
    /* Top 4 cards (My Income, Direct Referral, Weekly Reward, Weekly Lottery):
       4 equal square cards in one line, no decorative background.
       Sizes use cqw (1% of the card width) so content scales with the card. */
    .fx-top4.row {
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        justify-content: stretch !important; justify-items: stretch !important;
        width: 100% !important; max-width: none !important;
        gap: .75rem; margin: 0 0 1rem !important; padding: 0 !important;
    }
    .fx-top4.row > [class*="col-"] { width: auto !important; max-width: none !important; flex: none; padding: 0 !important; margin: 0 !important; min-width: 0; }
    @media (max-width: 575.98px) {
        .fx-top4.row { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; gap: .6rem; }
    }
    .fx-top-cards .card {
        width: 100% !important; max-width: none !important; height: auto !important; min-height: 0 !important;
        aspect-ratio: 1 / 1; overflow: hidden; container-type: inline-size;
        background-image: none !important;
    }
    .fx-top-cards .card::before,
    .fx-top-cards .card .card-body::before,
    .fx-top-cards .card .card-body::after { content: none !important; background: none !important; }
    .fx-top-cards .fx-stat-card::after { height: 3px !important; background-size: 100% 100% !important; background-repeat: no-repeat !important; }
    .fx-top-cards .card .card-body {
        display: flex !important; flex-direction: column; align-items: stretch;
        height: 100%; padding: 6cqw !important; gap: 3cqw;
    }
    /* header: identical on all 4 cards (icon box + one-line title + one-line sub) */
    .fx-top-cards .fx-info-head { display: flex; flex-direction: row; align-items: center; gap: 3cqw; margin: 0 !important; height: 19cqw; }
    .fx-top-cards .fx-info-icon {
        flex: 0 0 auto; width: 24cqw !important; height: 19cqw !important; padding: 0 !important;
        background: none !important; box-shadow: none !important; border-radius: 0;
        display: inline-flex; align-items: center; justify-content: flex-start; overflow: visible;
    }
    .fx-top-cards .fx-info-icon img { width: 100% !important; height: 100% !important; max-width: none; object-fit: contain; object-position: left center; }
    .fx-top-cards .fx-weekly-card .fx-info-icon img { width: 19cqw !important; border-radius: 22%; }
    /* Direct Referral: smaller icon pinned to the top-left corner of the card */
    .fx-top-cards .fx-direct-tree .fx-info-head { align-items: flex-start; }
    .fx-top-cards .fx-direct-tree .fx-info-icon { align-items: flex-start; }
    .fx-top-cards .fx-direct-tree .fx-info-icon img { width: 17cqw !important; height: auto !important; object-fit: contain; object-position: left top; transform: none; }
    .fx-top-cards .fx-direct-tree .fx-info-head > div { padding-top: 1cqw; }
    .fx-top-cards .fx-info-head > div { min-width: 0; flex: 1; }
    .fx-top-cards .fx-info-title { font-size: 5.8cqw !important; line-height: 1.2; white-space: nowrap; }
    .fx-top-cards .fx-info-sub { font-size: 4cqw !important; line-height: 1.25; margin: .5cqw 0 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    /* same card colour on all four */
    .fx-top-cards .card { background: #061747 !important; }
    /* Weekly Reward card: trophy photo behind the content, dark overlay keeps text readable */
    .fx-top-cards .fx-weekly-card.fx-reward-bg.card {
        background-color: #061747 !important;
        background-image: linear-gradient(180deg, rgba(6, 24, 80, .50) 0%, rgba(6, 24, 80, .68) 38%, rgba(6, 24, 80, .92) 100%), url('{{ URL::to('/') }}/assets/images/weekly-reward-bg.jpg') !important;
        background-size: cover !important;
        background-position: 30% center !important;
        background-repeat: no-repeat !important;
    }
    /* Weekly Lottery card: background photo with the same dark overlay */
    .fx-top-cards .fx-weekly-card.fx-lottery-bg.card {
        background-color: #061747 !important;
        background-image: linear-gradient(180deg, rgba(6, 24, 80, .62) 0%, rgba(6, 24, 80, .76) 38%, rgba(6, 24, 80, .94) 100%), url('{{ URL::to('/') }}/assets/images/weekly-lottery-bg.jpg') !important;
        background-size: cover !important;
        background-position: center !important;
        background-repeat: no-repeat !important;
    }
    /* Direct Referral card: tree picture behind the content with the same dark overlay */
    .fx-top-cards .fx-direct-tree.fx-direct-bg.card {
        background-color: #061747 !important;
        background-image: linear-gradient(180deg, rgba(6, 23, 71, .50) 0%, rgba(6, 23, 71, .66) 40%, rgba(6, 23, 71, .88) 100%), url('{{ URL::to('/') }}/assets/images/direct-referral-bg.jpg') !important;
        background-size: cover !important;
        background-position: center !important;
        background-repeat: no-repeat !important;
    }
    /* status value */
    .fx-state.is-on { color: #6ee7a0 !important; }
    .fx-state.is-off { color: #ffffff !important; }
    /* all text on the 4 cards in white */
    .fx-top-cards .fx-info-title,
    .fx-top-cards .fx-weekly-val,
    .fx-top-cards .fx-income-amount,
    .fx-top-cards .fx-income-label { color: #ffffff !important; }
    .fx-top-cards .fx-info-sub,
    .fx-top-cards .fx-weekly-key { color: rgba(255, 255, 255, .92) !important; }
    .fx-top-cards .card .card-body { text-shadow: 0 1px 3px rgba(0, 0, 0, .55); }
    /* My Income + Direct Referral figures */
    .fx-top-cards .fx-income-total { margin: 0; }
    .fx-top-cards .fx-income-label { font-size: 4.6cqw !important; }
    .fx-top-cards .fx-income-amount { font-size: 12cqw !important; line-height: 1.1; }
    .fx-top-cards .fx-withdraw-btn { width: 100%; max-width: 100%; box-sizing: border-box; display: flex; align-items: center; justify-content: center; gap: 1.5cqw; margin-top: auto; padding: 2.6cqw 3cqw !important; font-size: 5cqw !important; line-height: 1.2; }
    /* Weekly Reward + Weekly Lottery rows */
    .fx-weekly-rows { display: flex; flex-direction: column; margin-top: auto; }
    .fx-weekly-row {
        display: flex; align-items: center; justify-content: space-between; gap: 2cqw;
        padding: 2cqw 0; border-bottom: 1px dashed rgba(139, 63, 214, .22); white-space: nowrap;
    }
    .fx-weekly-row:last-child { border-bottom: 0; padding-bottom: 0; }
    .fx-weekly-key { font-size: 4.2cqw; letter-spacing: .03em; text-transform: uppercase; color: var(--gt-text-muted, #9c9488); overflow: hidden; text-overflow: ellipsis; }
    .fx-weekly-val { font-size: 5.6cqw; font-weight: 800; color: var(--gt-heading, #ece5f7); }
    @keyframes mf-pulse-success {
        0% { box-shadow: 0 0 0 0 rgba(47, 191, 113, 0.5); }
        70% { box-shadow: 0 0 0 8px rgba(47, 191, 113, 0); }
        100% { box-shadow: 0 0 0 0 rgba(47, 191, 113, 0); }
    }
    @media (prefers-reduced-motion: reduce) {
        .fx-card-title .badge.bg-success,
        .fx-info-title .badge.bg-success { animation: none; }
    }
</style>
@endsection
@section('content')
<div class="pc-container">
    <div class="pc-content">
        <div class="fx-hero">
            <h2>Welcome, {{ $user->firstname ?: 'Leader' }}</h2>
            <div class="fx-hero-ticker">
                <div class="fx-hero-ticker-track">
                    <span>Veyrix Slot Plan — activate slots, grow directs, earn Sponsor Income instantly.</span>
                    <span aria-hidden="true">Veyrix Slot Plan — activate slots, grow directs, earn Sponsor Income instantly.</span>
                </div>
            </div>
        </div>

        <section class="fx-dashboard-intro" aria-label="Account summary">
            <div class="fx-dashboard-user">
                <div class="fx-dashboard-avatar" aria-hidden="true">{{ strtoupper(substr($user->firstname ?: 'M', 0, 1)) }}</div>
                <div class="min-w-0">
                    <div class="fx-dashboard-name-row">
                        <span class="fx-dashboard-name text-truncate">{{ $displayName }}</span>
                        @if($walletFull)
                            <button type="button" class="fx-copy-btn fx-id-copy" data-copy="{{ $walletFull }}" title="Copy wallet address" aria-label="Copy wallet address"><i class="ti ti-copy"></i></button>
                        @endif
                    </div>
                    <div class="fx-dashboard-id">
                        <span>ID: {{ $fx->system_id ?? '—' }}</span>
                    </div>
                </div>
            </div>
            <span class="fx-status">{{ strtoupper($fx->activation_status) }}</span>
        </section>

        {{-- Profile + Referral --}}
        <div class="fx-section-heading">Account Overview</div>
        <div class="row g-3 mb-3">
            <div class="col-12">
                <div class="card fx-referral-card mb-0">
                    <div class="card-body">
                        <div class="fx-info-head">
                            <span class="fx-info-icon"><i class="ti ti-user-plus"></i></span>
                            <div class="min-w-0">
                                <div class="fx-info-title">Referral Link</div>
                                <div class="fx-info-sub">Invite directs, earn Sponsor Income</div>
                            </div>
                        </div>
                        <div class="fx-field">
                            <div class="fx-field-text">
                                <span class="fx-field-label">Referral Link</span>
                                <span class="fx-field-value" title="{{ $referralLink }}">{{ $referralLink }}</span>
                            </div>
                            <button type="button" class="fx-copy-btn" data-copy="{{ $referralLink }}" @disabled(!$walletFull) title="Copy referral link">
                                <i class="ti ti-copy"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="fx-section-heading">Wallet &amp; Progress</div>
        <div class="row g-3 mb-3">
            <div class="col-12">
                <div class="card fx-referral-card mb-0">
                    <div class="card-body">
                        <div class="fx-info-head">
                            <span class="fx-info-icon"><i class="ti ti-wallet"></i></span>
                            <div class="min-w-0">
                                <div class="fx-info-title">
                                    {{ ($fx->demo_mode ?? false) ? 'Demo Wallet' : 'Wallet' }}
                                    @if($fx->demo_mode ?? false)
                                        <span class="badge bg-info">Mock USDT</span>
                                    @endif
                                </div>
                                @if($fx->chain_mode ?? false)
                                    <div class="fx-info-sub">Your connected wallet &middot; <b class="fx-wal-avail" data-wal="avail">loading&hellip;</b> USDT available</div>
                                @else
                                    <div class="fx-info-sub">{{ ($fx->demo_mode ?? false) ? number_format($fx->mock_balance ?? 0, 2).' Mock USDT available for slot activation' : 'Your connected wallet' }}</div>
                                @endif
                            </div>
                        </div>
                        <div class="fx-field">
                            <div class="fx-field-text">
                                <span class="fx-field-label">Wallet Address</span>
                                <span class="fx-field-value" title="{{ $fx->wallet_address ?? '' }}">
                                    {{ !empty($fx->wallet_address) ? obscureAddress($fx->wallet_address) : '—' }}
                                </span>
                            </div>
                            <button type="button" class="fx-copy-btn" data-copy="{{ $fx->wallet_address ?? '' }}" @disabled(empty($fx->wallet_address)) title="Copy wallet address">
                                <i class="ti ti-copy"></i>
                            </button>
                        </div>
                        @if($fx->chain_mode ?? false)
                            {{-- Live USDT balance (BNB Testnet, Veyrix Mock USDT) and how it was reached:
                                 added (faucet / transfers) - spent on slots + income received = wallet total --}}
                            <div class="fx-wal" id="fxWallet" data-url="{{ url('veyrix-chain/wallet-balance') }}"
                                 data-income="{{ round((float) ($fx->total_income ?? 0), 2) }}" data-spent="{{ round((float) ($fx->slots_spent ?? 0), 2) }}">
                                <div class="fx-wal-flow">
                                    <div class="fx-wal-item">
                                        <span class="fx-wal-label">USDT Added</span>
                                        <b data-wal="own">&hellip;</b>
                                        <small>faucet / transfers in</small>
                                    </div>
                                    <div class="fx-wal-item is-neg">
                                        <span class="fx-wal-label">Spent on Slots</span>
                                        <b>&minus;${{ number_format((float) ($fx->slots_spent ?? 0), 2) }}</b>
                                        <small>slot purchases</small>
                                    </div>
                                    <div class="fx-wal-item is-pos">
                                        <span class="fx-wal-label">Income Received</span>
                                        <b>+${{ number_format((float) ($fx->total_income ?? 0), 2) }}</b>
                                        <small>after 5% fee</small>
                                    </div>
                                    <div class="fx-wal-item is-total">
                                        <span class="fx-wal-label">Wallet Total Now</span>
                                        <b data-wal="balance">&hellip;</b>
                                        <small>live from blockchain</small>
                                    </div>
                                </div>
                                <div class="fx-wal-foot">
                                    <span data-wal="note">Reading your wallet&hellip;</span>
                                    <button type="button" class="fx-wal-refresh" data-wal="refresh" title="Refresh balance"><i class="ti ti-refresh"></i> Refresh</button>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- My Income + Direct Referral (side by side, above the stat cards) --}}
        <div class="row g-3 mb-3 fx-top-cards fx-top4">
            {{-- My Income: total income + Withdraw button --}}
            <div class="col-6 col-md-3">
                <div class="card fx-referral-card fx-income-card h-100 mb-0">
                    <div class="card-body">
                        <div class="fx-info-head">
                            <span class="fx-info-icon fx-info-icon-img"><img src="{{ URL::to('/') }}/assets/images/income-growth.png" alt="My Income"></span>
                            <div class="min-w-0">
                                <div class="fx-info-title">My Income</div>
                                <div class="fx-info-sub">Your total earnings</div>
                            </div>
                        </div>
                        <div class="fx-income-total">
                            <span class="fx-income-label">Total Income</span>
                            {{-- NOTE: field name badlo jo total income no field alag hoy --}}
                            <span class="fx-income-amount">${{ number_format($fx->total_income ?? ($fx->total_received_direct ?? 0), 2) }}</span>
                        </div>
                        <a href="{{ URL::to('/') }}/veyrix-withdraw" class="btn btn-primary fx-withdraw-btn"><i class="ti ti-arrow-down-circle me-1"></i> Withdraw</a>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card fx-stat-card fx-direct-tree fx-direct-bg accent-teal mb-0"><div class="card-body">
                    <div class="fx-info-head">
                        <span class="fx-info-icon fx-info-icon-img"><img src="{{ URL::to('/') }}/assets/images/veyrix-tree.png" alt="Direct Referral"></span>
                        <div class="min-w-0">
                            <div class="fx-info-title">Direct Referral</div>
                            <div class="fx-info-sub">Your direct members</div>
                        </div>
                    </div>
                    <div class="fx-direct-body">
                        <div class="fx-income-total">
                            <span class="fx-income-label">Total Direct</span>
                            <span class="fx-income-amount">{{ $fx->direct_referral_count ?? 0 }}</span>
                        </div>
                    </div>
                </div></div>
            </div>

            {{-- Weekly Reward (top 3 by NEW directs of the week, min 2) --}}
            @php
                // Display only: values come from existing $fx fields, no logic changed.
                $vx = $fx->veyrix ?? null; // set when the Veyrix module is on (VeyrixPoolService::dashboardSummary)
                $wrDirects = $vx ? (int) ($vx->week_directs ?? 0) : (int) ($fx->direct_referral_count ?? 0);
                $wrRequired = $vx ? (int) $vx->reward_required : 2;
                $wrEligible = $vx ? (bool) $vx->reward_eligible : $wrDirects >= $wrRequired;
                $wrPool = $vx ? $vx->reward_pool : null;
                $wrWon = $vx ? (float) $vx->reward_won : 0.0;
                $weekEndAt = ($vx && isset($vx->week_end)) ? \Carbon\Carbon::parse($vx->week_end) : \Carbon\Carbon::now()->startOfWeek(\Carbon\Carbon::MONDAY)->endOfWeek(\Carbon\Carbon::SUNDAY);
                $wrEnd = $weekEndAt->toIso8601String();
            @endphp
            <div class="col-6 col-md-3">
                <div class="card fx-stat-card fx-weekly-card fx-reward-bg accent-violet mb-0"><div class="card-body">
                    <div class="fx-info-head">
                        <span class="fx-info-icon fx-info-icon-img"><img src="{{ URL::to('/') }}/assets/images/weekly-reward-gift.png" alt="Weekly Reward"></span>
                        <div class="min-w-0">
                            <div class="fx-info-title">
                                Weekly Reward
                            </div>
                            <div class="fx-info-sub">1st 1% · 2nd 0.6% · 3rd 0.4%</div>
                        </div>
                    </div>
                    <div class="fx-weekly-rows">
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Status</span>
                            <span class="fx-weekly-val fx-state {{ $wrEligible ? 'is-on' : 'is-off' }}" @unless($wrEligible) title="Get at least {{ $wrRequired }} new directs this week to enter the weekly reward." @endunless>{{ $wrEligible ? 'Eligible' : 'Not eligible' }}</span>
                        </div>
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Weekly Pool</span>
                            <span class="fx-weekly-val">{{ $wrPool !== null ? '$'.number_format((float) $wrPool, 2) : '—' }}</span>
                        </div>
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">This Week's Directs</span>
                            <span class="fx-weekly-val">{{ $wrDirects }} / {{ $wrRequired }}</span>
                        </div>
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Total Won</span>
                            <span class="fx-weekly-val">${{ number_format($wrWon, 2) }}</span>
                        </div>
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Draw Closes In</span>
                            <span class="fx-weekly-val fx-countdown" @if($wrEnd) data-end="{{ $wrEnd }}" @endif>—</span>
                        </div>
                    </div>
                </div></div>
            </div>

            {{-- Weekly Lottery (one winner takes the whole pool; needs $10 + $20 slots) --}}
            @php
                // Entry = Slot 1 ($10) and Slot 2 ($20) both bought.
                $wlEligible = $vx ? (bool) $vx->lottery_eligible : (int) ($fx->current_slot ?? 0) >= 2;
                $wlPool = $vx ? $vx->lottery_pool : null;
                $wlWon = $vx ? (float) $vx->lottery_won : 0.0;
                $wlEnd = $weekEndAt->toIso8601String();
            @endphp
            <div class="col-6 col-md-3">
                <div class="card fx-stat-card fx-weekly-card fx-lottery-bg accent-pink mb-0"><div class="card-body">
                    <div class="fx-info-head">
                        <span class="fx-info-icon fx-info-icon-img"><img src="{{ URL::to('/') }}/assets/images/weekly-lottery.png" alt="Weekly Lottery"></span>
                        <div class="min-w-0">
                            <div class="fx-info-title">
                                Weekly Lottery
                            </div>
                            <div class="fx-info-sub">1 winner takes the full pool</div>
                        </div>
                    </div>
                    <div class="fx-weekly-rows">
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Status</span>
                            <span class="fx-weekly-val fx-state {{ $wlEligible ? 'is-on' : 'is-off' }}" @unless($wlEligible) title="Activate both Slot 1 ($10) and Slot 2 ($20) to enter the lottery." @endunless>{{ $wlEligible ? 'Entered' : 'Not entered' }}</span>
                        </div>
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Lottery Pool</span>
                            <span class="fx-weekly-val">{{ $wlPool !== null ? '$'.number_format((float) $wlPool, 2) : '—' }}</span>
                        </div>
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Entry Slots</span>
                            <span class="fx-weekly-val">$10 + $20</span>
                        </div>
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Total Won</span>
                            <span class="fx-weekly-val">${{ number_format($wlWon, 2) }}</span>
                        </div>
                        <div class="fx-weekly-row">
                            <span class="fx-weekly-key">Draw Closes In</span>
                            <span class="fx-weekly-val fx-countdown" @if($wlEnd) data-end="{{ $wlEnd }}" @endif>—</span>
                        </div>
                    </div>
                </div></div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-pink mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-id"></i></div>
                    <div class="fx-label">System ID</div>
                    <p class="fx-value text-plain">{{ $fx->system_id ?? '—' }}</p>
                </div></div>
            </div>
{{-- <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-pink mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-user-plus"></i></div>
                    <div class="fx-label d-flex align-items-center justify-content-between">
                        <span>Invited By</span>
                        @if($fx->invited_by_username)
                            <button type="button" class="fx-copy-btn fx-copy-btn-mini" data-copy="{{ $fx->invited_by_username }}" title="Copy upline address">
                                <i class="ti ti-copy"></i>
                            </button>
                        @endif
                    </div>
                    <p class="fx-value text-plain mb-0">{{ $fx->invited_by_username ? obscureAddress($fx->invited_by_username) : '—' }}</p>
                </div></div>
            </div>
              <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-teal mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-shield-check"></i></div>
                    <div class="fx-label">Activation Status</div>
                    <p class="fx-value text-plain">{{ ucfirst($fx->activation_status) }}</p>
                </div></div>
            </div>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-violet mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-user-plus"></i></div>
                    <div class="fx-label">Direct Referral</div>
                    <p class="fx-value text-plain">{{ $fx->direct_referral_count ?? 0 }}</p>
                </div></div>
            </div>
            <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-blue mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-users"></i></div>
                    <div class="fx-label">Total Team</div>
                    <p class="fx-value text-plain">{{ $fx->total_team_count ?? 0 }}</p>
                </div></div>
            </div> --}}
            <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-violet mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-layout-grid"></i></div>
                    <div class="fx-label">Current Slot</div>
                    <p class="fx-value text-plain">{{ $fx->current_slot > 0 ? 'Slot '.$fx->current_slot : 'None' }}</p>
                </div></div>
            </div>
{{-- <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-blue mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-arrow-up-circle"></i></div>
                    <div class="fx-label">Next Slot</div>
                    <p class="fx-value text-plain">{{ $fx->next_slot > 0 ? 'Slot '.$fx->next_slot.' ($'.$fx->next_slot_amount.')' : 'Complete' }}</p>
                </div></div>
            </div>
          
 --}}
            <!-- <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-pink mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-arrow-down-circle"></i></div>
                    <div class="fx-label">Total Withdrawn</div>
                    <p class="fx-value">${{ number_format($fx->total_withdrawn, 2) }}</p>
                </div></div>
            </div> -->
           
            <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-violet mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-lock"></i></div>
                    <div class="fx-label">Income Balance</div>
                    <p class="fx-value text-gold">${{ number_format($fx->available_wallet ?? 0, 2) }}</p>
                </div></div>
            </div>
             <div class="col-6 col-md-4 col-xl-3">
                <div class="card fx-stat-card accent-blue mb-0"><div class="card-body">
                    <div class="fx-icon-badge"><i class="ti ti-wallet" style="color:#fff;"></i></div>
                    <div class="fx-label">Total Received (Net Withdrawn)</div>
                    <p class="fx-value">${{ number_format($fx->total_received_direct ?? 0, 2) }}</p>
                </div></div>
            </div>
        </div>
    </div>
</div>
@endsection
@section('jscontent')
<script>
/* Chain mode wallet card: live Mock USDT balance + "added - slots + income = total" */
(function () {
    var box = document.getElementById('fxWallet');
    if (!box) { return; }
    var q = function (k) { return document.querySelectorAll('[data-wal="' + k + '"]'); };
    var set = function (k, t) { q(k).forEach(function (el) { el.textContent = t; }); };
    var money = function (n) { return '$' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var income = parseFloat(box.dataset.income) || 0, spent = parseFloat(box.dataset.spent) || 0;
    var btn = q('refresh')[0], foot = box.querySelector('.fx-wal-foot');
    function load() {
        if (btn) { btn.disabled = true; }
        set('note', 'Reading your wallet\u2026');
        fetch(box.dataset.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.success) { throw new Error((d && d.error) || 'Could not read the wallet.'); }
                var bal = Math.round(d.balance * 100) / 100;
                var own = Math.round((bal - income + spent) * 100) / 100;
                set('balance', money(bal));
                set('avail', Number(bal).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                set('own', money(own));
                var note = money(own) + ' added \u2212 ' + money(spent) + ' slots + ' + money(income) + ' income = ' + money(bal) + ' in your wallet';
                if (d.unpaid > 0) { note += ' \u00b7 ' + money(d.unpaid) + ' waiting in the contract'; }
                set('note', note);
                foot.classList.remove('is-error');
            })
            .catch(function (e) {
                set('balance', '\u2014'); set('own', '\u2014'); set('avail', '\u2014');
                set('note', e.message || 'Could not read the wallet.');
                foot.classList.add('is-error');
            })
            .finally(function () { if (btn) { btn.disabled = false; } });
    }
    if (btn) { btn.addEventListener('click', load); }
    load();
})();
(function () {
    function copyText(text) {
        if (!text) { return Promise.reject(); }
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            var area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.left = '-9999px';
            document.body.appendChild(area);
            area.select();
            try {
                document.execCommand('copy') ? resolve() : reject();
            } catch (e) {
                reject(e);
            } finally {
                document.body.removeChild(area);
            }
        });
    }

    // Live countdown for the Weekly Reward / Weekly Lottery "Draw Closes In" rows.
    // The server sends the end of the current week (Sunday 23:59:59) as an ISO string.
    var countdownEls = document.querySelectorAll('.fx-countdown[data-end]');
    function tickCountdown() {
        countdownEls.forEach(function (el) {
            var end = new Date(el.getAttribute('data-end')).getTime();
            var diff = end - Date.now();
            if (isNaN(end) || diff <= 0) { el.textContent = 'Closed'; return; }
            var d = Math.floor(diff / 86400000);
            var h = Math.floor((diff % 86400000) / 3600000);
            var m = Math.floor((diff % 3600000) / 60000);
            el.textContent = d + 'd ' + h + 'h ' + m + 'm';
        });
    }
    if (countdownEls.length) { tickCountdown(); setInterval(tickCountdown, 30000); }

    document.querySelectorAll('.fx-copy-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var value = btn.getAttribute('data-copy') || '';
            copyText(value).then(function () {
                if (typeof successalert === 'function') {
                    successalert('Copied successfully!');
                } else {
                    btn.textContent = 'Copied';
                    setTimeout(function () { btn.innerHTML = '<i class="ti ti-copy"></i> Copy'; }, 1200);
                }
            }).catch(function () {
                if (typeof erroralert === 'function') {
                    erroralert('Unable to copy');
                }
            });
        });
    });
})();
</script>
@endsection