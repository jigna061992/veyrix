@extends('admin.master')
@section('title', 'Dashboard')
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
    /* Welcome card (Veyrix admin theme: dark navy + electric blue + cyan) */
    .fx-welcome {
        position: relative;
        display: flex;
        align-items: center;
        gap: 1rem;
        min-height: 104px;
        padding: 1rem 1.3rem;
        margin-bottom: 1.25rem;
        border-radius: 16px;
        overflow: hidden;
        background: linear-gradient(120deg, #0a1b4a 0%, #06122f 55%, #07163c 100%);
        border: 1px solid rgba(8, 123, 255, .55);
        box-shadow: inset 0 0 0 1px rgba(0, 217, 255, .08), 0 0 26px rgba(8, 123, 255, .28);
    }
    /* soft cyan light streak along the bottom edge */
    .fx-welcome::before {
        content: "";
        position: absolute;
        left: 8%; right: 8%; bottom: -1px;
        height: 2px;
        background: linear-gradient(90deg, transparent, #00d9ff 35%, #087bff 70%, transparent);
        box-shadow: 0 0 14px 2px rgba(0, 217, 255, .55);
        pointer-events: none;
    }
    .fx-welcome-avatar {
        position: relative;
        z-index: 1;
        flex: 0 0 auto;
        width: 60px; height: 60px;
        border-radius: 50%;
        display: inline-flex; align-items: center; justify-content: center;
        background: linear-gradient(145deg, #2f8bff, #0a52d8);
        border: 2px solid rgba(255, 255, 255, .28);
        box-shadow: 0 0 20px rgba(8, 123, 255, .65);
        color: #ffffff;
    }
    .fx-welcome-avatar svg { display: block; }
    .fx-welcome-text { position: relative; z-index: 1; min-width: 0; }
    .fx-welcome-kicker { display: block; font-size: .95rem; font-weight: 500; color: #bcd3f5; line-height: 1.2; }
    .fx-welcome-name {
        margin: .1rem 0 .15rem;
        font-size: 1.6rem; font-weight: 700; line-height: 1.15;
        color: #ffffff !important;
        text-shadow: 0 2px 10px rgba(0, 0, 0, .35);
    }
    .fx-welcome-sub { display: block; font-size: .82rem; color: #9fbbe3; }
    .fx-welcome-video {
        position: absolute; inset: 0;
        width: 100%; height: 100%;
        object-fit: cover; object-position: center;
        z-index: 0; pointer-events: none;
    }
    /* dark navy shade: strongest behind the text on the left, lighter on the right */
    .fx-welcome-shade {
        position: absolute; inset: 0; z-index: 0; pointer-events: none;
        background: linear-gradient(90deg, rgba(5, 11, 32, .92) 0%, rgba(6, 18, 47, .78) 45%, rgba(6, 18, 47, .45) 100%);
    }
    @media (prefers-reduced-motion: reduce) {
        .fx-welcome-video { display: none; }
        .fx-welcome { background-image: url('{{ URL::to('/') }}/assets/images/admin-welcome-poster.jpg'); background-size: cover; background-position: center; }
    }
    @media (max-width: 575.98px) {
        .fx-welcome { padding: .9rem 1rem; min-height: 92px; }
        .fx-welcome-avatar { width: 50px; height: 50px; }
        .fx-welcome-avatar svg { width: 26px; height: 26px; }
        .fx-welcome-name { font-size: 1.3rem; }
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
    /* My Income card: growth-chart picture behind the content with the same dark overlay */
    .fx-top-cards .fx-income-card.fx-income-bg.card {
        background-color: #061747 !important;
        background-image: linear-gradient(180deg, rgba(6, 23, 71, .42) 0%, rgba(6, 23, 71, .62) 40%, rgba(6, 23, 71, .90) 100%), url('{{ URL::to('/') }}/assets/images/income-back.jpg') !important;
        background-size: cover !important;
        background-position: center 30% !important;
        background-repeat: no-repeat !important;
    }
    /* My Income card: bigger text, big income number, icon inside a sky-blue box */
    .fx-top-cards .fx-income-card.fx-income-bg .fx-info-head { height: auto; gap: 3.5cqw; }
    .fx-top-cards .fx-income-card.fx-income-bg .fx-info-icon {
        width: 17cqw !important; height: 17cqw !important; flex: 0 0 17cqw;
        background: #38bdf8 !important; border-radius: 4cqw;
        box-shadow: 0 0 4cqw rgba(56, 189, 248, .55) !important;
        align-items: center; justify-content: center;
    }
    .fx-top-cards .fx-income-card.fx-income-bg .fx-info-icon img {
        width: 11cqw !important; height: 11cqw !important; object-fit: contain; object-position: center;
    }
    .fx-top-cards .fx-income-card.fx-income-bg .fx-info-title { font-size: 6.8cqw !important; font-weight: 800; }
    .fx-top-cards .fx-income-card.fx-income-bg .fx-info-sub { font-size: 4.6cqw !important; }
    .fx-top-cards .fx-income-card.fx-income-bg .fx-income-label { font-size: 5.6cqw !important; font-weight: 700; }
    .fx-top-cards .fx-income-card.fx-income-bg .fx-income-amount { font-size: 15.5cqw !important; font-weight: 800; white-space: nowrap; }
    .fx-top-cards .fx-income-card.fx-income-bg .fx-withdraw-btn { font-size: 5.8cqw !important; }
    /* Direct Referral card: same bigger text + sky-blue icon box as My Income */
    /* same padding / top position as My Income so the header sits on the same line */
    .fx-top-cards .fx-direct-tree.fx-direct-bg.card .card-body {
        padding: 6cqw !important; gap: 3cqw; justify-content: flex-start !important; align-items: stretch !important;
    }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-info-head { width: auto; margin: 0 !important; }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-info-head > div { margin: 0; }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-direct-body { display: block; width: auto; margin: 0; }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-info-head { height: auto; gap: 3.5cqw; align-items: center; }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-info-head > div { padding-top: 0; }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-info-icon {
        width: 17cqw !important; height: 17cqw !important; flex: 0 0 17cqw;
        background: #38bdf8 !important; border-radius: 4cqw;
        box-shadow: 0 0 4cqw rgba(56, 189, 248, .55) !important;
        align-items: center; justify-content: center;
    }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-info-icon img {
        width: 11cqw !important; height: 11cqw !important; object-fit: contain; object-position: center;
    }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-info-title { font-size: 6.8cqw !important; font-weight: 800; }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-info-sub { font-size: 4.6cqw !important; }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-income-label { font-size: 5.6cqw !important; font-weight: 700; }
    .fx-top-cards .fx-direct-tree.fx-direct-bg .fx-income-amount { font-size: 15.5cqw !important; font-weight: 800; white-space: nowrap; }
    /* Weekly Reward card: only Status + Total Won, bigger text, sky-blue icon box */
    .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-info-head { height: auto; gap: 3.5cqw; }
    .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-info-icon {
        width: 17cqw !important; height: 17cqw !important; flex: 0 0 17cqw;
        background: #38bdf8 !important; border-radius: 4cqw;
        box-shadow: 0 0 4cqw rgba(56, 189, 248, .55) !important;
        align-items: center; justify-content: center;
    }
    .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-info-icon img {
        width: 11cqw !important; height: 11cqw !important; border-radius: 0; object-fit: contain; object-position: center;
    }
    .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-info-title { font-size: 6.8cqw !important; font-weight: 800; }
    .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-info-sub { font-size: 4.6cqw !important; }
    .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-weekly-key { font-size: 5.6cqw; font-weight: 700; }
    .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-weekly-val { font-size: 7.6cqw; font-weight: 800; }
    .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-weekly-row { padding: 3.2cqw 0; }
    /* Weekly Lottery card: only Status + Total Won, bigger text, sky-blue icon box */
    .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-info-head { height: auto; gap: 3.5cqw; }
    .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-info-icon {
        width: 17cqw !important; height: 17cqw !important; flex: 0 0 17cqw;
        background: #38bdf8 !important; border-radius: 4cqw;
        box-shadow: 0 0 4cqw rgba(56, 189, 248, .55) !important;
        align-items: center; justify-content: center;
    }
    .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-info-icon img {
        width: 11cqw !important; height: 11cqw !important; border-radius: 0; object-fit: contain; object-position: center;
    }
    .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-info-title { font-size: 6.8cqw !important; font-weight: 800; }
    .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-info-sub { font-size: 4.6cqw !important; }
    .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-weekly-key { font-size: 5.6cqw; font-weight: 700; }
    .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-weekly-val { font-size: 7.6cqw; font-weight: 800; }
    .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-weekly-row { padding: 3.2cqw 0; }
    /* Mobile: 4 top cards no longer square, height = content (tallest card), no empty space at the bottom */
    @media (max-width: 575.98px) {
        .fx-top4.row { margin-bottom: .6rem !important; }
        .fx-top4.row > [class*="col-"] { display: flex; }
        .fx-top-cards .card { aspect-ratio: auto !important; flex: 1 1 auto; }
        .fx-top-cards .card .card-body { padding: 5cqw !important; gap: 2.5cqw; }
        .fx-top-cards .fx-weekly-card .fx-weekly-rows { margin-top: 0; }
        .fx-top-cards .fx-weekly-card.fx-reward-bg .fx-weekly-row,
        .fx-top-cards .fx-weekly-card.fx-lottery-bg .fx-weekly-row { padding: 2.4cqw 0; }
        .fx-top-cards .fx-income-card .fx-withdraw-btn { margin-top: 1cqw; }
    }
    /* ===== Commission details: full-width card under the 4 top cards ===== */
    .fx-commission-card.card {
        background-color: #061747 !important;
        background-image: linear-gradient(150deg, rgba(45, 115, 255, .22), rgba(6, 23, 71, .0) 60%) !important;
        border: 1px solid rgba(56, 189, 248, .35); border-radius: 16px; width: 100%;
    }
    .fx-commission-card .card-body { padding: .85rem 1.1rem !important; display: flex; flex-direction: column; gap: .7rem; }
    .fx-comm-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
    .fx-comm-title-wrap { display: flex; align-items: center; gap: .9rem; min-width: 0; }
    .fx-comm-icon {
        width: 46px; height: 46px; flex: 0 0 46px; border-radius: 12px; background: #38bdf8; color: #fff;
        display: inline-flex; align-items: center; justify-content: center; font-size: 1.7rem;
        box-shadow: 0 0 22px rgba(56, 189, 248, .55);
    }
    .fx-comm-title { color: #fff; font-size: 1.35rem; font-weight: 800; line-height: 1.2; margin: 0; }
    .fx-comm-sub { color: rgba(255, 255, 255, .8); font-size: .85rem; margin: 2px 0 0; }
    .fx-comm-link {
        display: inline-flex; align-items: center; gap: .35rem; padding: .5rem 1rem; border-radius: 10px;
        background: linear-gradient(120deg, #2d73ff, #1ab6ff); color: #fff !important; font-weight: 700; font-size: .9rem; text-decoration: none;
    }
    .fx-comm-icon img { width: 36px; height: 36px; object-fit: contain; display: block; }
    .fx-comm-link:hover { opacity: .9; }
    .fx-comm-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; }
    .fx-comm-stat { background: rgba(255, 255, 255, .05); border: 1px solid rgba(56, 189, 248, .22); border-radius: 12px; padding: .55rem .9rem; }
    .fx-comm-stat-label { color: rgba(255, 255, 255, .85); font-size: .78rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
    .fx-comm-stat-value { color: #fff; font-size: 1.55rem; font-weight: 800; line-height: 1.2; margin-top: .15rem; white-space: nowrap; }
    .fx-comm-stat.is-total { background: rgba(56, 189, 248, .14); border-color: rgba(56, 189, 248, .5); }
    .fx-comm-cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); gap: 1rem; }
    .fx-comm-box-title { color: #fff; font-size: .9rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; margin: 0 0 .5rem; }
    .fx-comm-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .6rem 0; border-bottom: 1px dashed rgba(56, 189, 248, .25); }
    .fx-comm-row:last-child { border-bottom: 0; }
    .fx-comm-row-main { min-width: 0; }
    .fx-comm-row-name { color: #fff; font-weight: 700; font-size: .95rem; }
    .fx-comm-row-meta { color: rgba(255, 255, 255, .72); font-size: .78rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; }
    .fx-comm-row-amt { color: #fff; font-weight: 800; font-size: 1.05rem; white-space: nowrap; }
    .fx-comm-empty { color: rgba(255, 255, 255, .75); font-size: .9rem; padding: .6rem 0; }
    @media (max-width: 767.98px) {
        .fx-comm-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .fx-comm-cols { grid-template-columns: minmax(0, 1fr); }
        .fx-comm-stat-value { font-size: 1.35rem; }
    }
    @media (max-width: 575.98px) {
        .fx-commission-card .card-body { padding: 1rem !important; }
        .fx-comm-title { font-size: 1.15rem; }
        .fx-comm-icon { width: 40px; height: 40px; flex-basis: 40px; } .fx-comm-icon img { width: 30px; height: 30px; }
        .fx-comm-link { width: 100%; justify-content: center; }
    }
    /* Mobile: remove the empty gap between the last cards and the footer */
    @media (max-width: 767.98px) {
        .pc-container { padding-bottom: 0 !important; min-height: 0 !important; margin-bottom: 0 !important; }
        .pc-container .pc-content { padding-bottom: 0 !important; margin-bottom: 0 !important; }
        .pc-container .pc-content > :last-child { margin-bottom: 0 !important; }
        .pc-footer { margin-top: 74px !important; padding-top: .35rem !important; }
        .pc-footer .footer-wrapper .col { margin-top: 0 !important; }
    }
    /* keep a gap between the last card and the footer (wins over the mobile rule above).
       Padding, not margin: the last card's margin collapsed out of .pc-content. */
    .pc-container .pc-content { padding-bottom: 1.75rem !important; }
    .pc-container .pc-content > :last-child { margin-bottom: 0 !important; }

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

    /* admin extras */
    .fxa-form { display: flex; gap: .6rem; flex-wrap: wrap; margin-top: .25rem; }
    .fxa-form input[type=text] { flex: 1 1 320px; min-width: 0; min-height: 44px; border-radius: 10px; border: 1px solid rgba(56, 189, 248, .45); background: rgba(0, 0, 0, .28); color: #fff; padding: 0 .9rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .9rem; }
    .fxa-form input[type=text]:focus { outline: none; border-color: #38bdf8; box-shadow: 0 0 0 3px rgba(56, 189, 248, .18); }
    .fxa-btn { min-height: 44px; padding: 0 1.4rem; border: 0; border-radius: 10px; background: linear-gradient(120deg, #2d73ff, #1ab6ff); color: #fff; font-weight: 700; cursor: pointer; }
    .fxa-btn:hover { opacity: .9; }
    .fxa-alert { padding: .7rem 1rem; border-radius: 12px; margin-bottom: 1rem; font-size: .9rem; font-weight: 600; }
    .fxa-alert.ok { color: #b8ffe8; border: 1px solid rgba(0, 217, 154, .4); background: rgba(0, 170, 120, .15); }
    .fxa-alert.bad { color: #ffd2dc; border: 1px solid rgba(255, 90, 125, .4); background: rgba(220, 45, 90, .16); }
    .fx-comm-icon i { font-size: 1.6rem; }
    .fx-commission-card.card { margin-bottom: 1rem; }

    /* ===== Admin mockup cards (fxm-*) — navy + electric blue + cyan ===== */
    .fxm-card {
        position: relative; overflow: hidden; color: #ffffff;
        background: linear-gradient(135deg, #0b2260 0%, #06143a 100%);
        border: 1px solid rgba(60, 150, 255, .6);
        border-radius: 16px;
        box-shadow: inset 0 0 18px rgba(8, 123, 255, .18), 0 0 18px rgba(8, 123, 255, .25);
    }
    .fxm-grid-4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .85rem; margin-bottom: 1rem; }
    .fxm-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .85rem; margin-bottom: 1rem; }
    .fxm-tiles { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .85rem; margin-bottom: 1.25rem; }
    @media (max-width: 991.98px) {
        .fxm-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .fxm-tiles { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 767.98px) { .fxm-two { grid-template-columns: 1fr; } }

    /* image slot: reserved space for a picture you add later (dashed until it loads) */
    .fx-slot {
        position: relative; flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center;
        width: 64px; height: 64px; border-radius: 14px;
        border: 1px dashed rgba(0, 217, 255, .4); background: rgba(8, 123, 255, .06);
    }
    .fx-slot > img { width: 100%; height: 100%; object-fit: contain; display: block; }
    .fx-slot.is-loaded { border-color: transparent; background: none; }
    /* icon with its own white background (admin/income.png): show it as a rounded white tile */
    .fx-slot.fx-slot-tile.is-loaded { background: #ffffff; border-radius: 14px; padding: 5px; box-shadow: 0 0 14px rgba(0, 217, 255, .35); overflow: hidden; }
    .fx-slot.fx-slot-sm.fx-slot-tile.is-loaded { border-radius: 9px; padding: 3px; }
    .fx-slot-sm { width: 34px; height: 34px; border-radius: 10px; }
    .fx-slot-lg { width: 100%; height: 100%; min-height: 150px; border-radius: 16px; }
    .fx-slot-ghost { position: absolute; right: 8px; bottom: 6px; width: 64px; height: 64px; opacity: .5; border: 0; background: none; pointer-events: none; }
    .fx-slot-ghost.is-loaded { opacity: .35; }

    /* 4 stat cards */
    .fxm-stat { display: flex; align-items: center; gap: .75rem; padding: .9rem 1rem; min-height: 98px; }
    .fxm-stat .fx-slot:not(.fx-slot-ghost) { width: 56px; height: 56px; }
    .fxm-stat-body { position: relative; z-index: 1; min-width: 0; }
    .fxm-stat-value { font-size: clamp(1.05rem, 1.5vw, 1.5rem); font-weight: 700; line-height: 1.15; margin: 0; color: #ffffff; white-space: nowrap; }
    .fxm-stat-label { font-size: .88rem; color: #bcd3f5; margin-top: .15rem; }

    /* card header (icon + title + optional action) */
    .fxm-head { display: flex; align-items: center; gap: .65rem; padding: .85rem 1.1rem .5rem; }
    .fxm-title { margin: 0; font-size: 1.15rem; font-weight: 700; color: #ffffff !important; flex: 1; min-width: 0; }
    .fxm-pill {
        display: inline-flex; align-items: center; gap: .3rem; padding: .22rem .75rem; border-radius: 999px;
        font-size: .78rem; font-weight: 600; color: #dbe9ff; text-decoration: none;
        border: 1px solid rgba(60, 150, 255, .6); background: rgba(8, 123, 255, .14);
    }
    a.fxm-pill:hover { color: #ffffff; background: rgba(8, 123, 255, .3); }

    /* Business Overview */
    .fxm-chart { padding: 0 1rem .4rem; }
    .fxm-chart svg { width: 100%; height: auto; max-height: 190px; display: block; }
    /* chart on the left, Today / This Week / This Month stacked on the right (smaller card) */
    .fxm-bo-body { display: grid; grid-template-columns: minmax(0, 1fr) 210px; gap: .5rem; align-items: center; }
    .fxm-bo-body .fxm-mini { grid-template-columns: 1fr; gap: .35rem; padding: 0 1.1rem .9rem 0; }
    .fxm-bo-body .fxm-mini div { border-top: 0; border-left: 2px solid rgba(60, 150, 255, .45); padding: .35rem 0 .35rem .75rem; }
    @media (max-width: 767.98px) {
        .fxm-bo-body { grid-template-columns: 1fr; }
        .fxm-bo-body .fxm-mini { grid-template-columns: repeat(3, minmax(0, 1fr)); padding: .3rem 1.1rem 1rem; }
        .fxm-bo-body .fxm-mini div { border-left: 0; border-top: 1px dashed rgba(60, 150, 255, .35); padding: .5rem 0 0; }
    }
    .fxm-chart text { fill: #bcd3f5; font-size: 12px; }
    .fxm-chart-empty { padding: 1.2rem; text-align: center; color: #9fbbe3; font-size: .85rem; }
    .fxm-mini { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; padding: .3rem 1.1rem 1rem; }
    .fxm-mini div { border-top: 1px dashed rgba(60, 150, 255, .35); padding-top: .5rem; }
    .fxm-mini span { display: block; font-size: .72rem; letter-spacing: .04em; text-transform: uppercase; color: #9fbbe3; }
    .fxm-mini b { font-size: 1.02rem; color: #ffffff; }

    /* Commission Structure */
    .fxm-comm { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: .75rem; padding: 0 1.1rem 1rem; align-items: stretch; }
    @media (max-width: 575.98px) { .fxm-comm { grid-template-columns: 1fr; } .fx-slot-lg { min-height: 120px; } }
    .fxm-rows { display: flex; flex-direction: column; justify-content: center; }
    /* chart image is the background of the whole card; text sits on top */
    .fxm-comm-card { min-height: 330px; display: flex; flex-direction: column; }
    .fx-slot.fxm-comm-bg { position: absolute; inset: 0; width: auto; height: auto; border: 0; border-radius: 0; background: #06143a; z-index: 0; pointer-events: none; }
    .fx-slot.fxm-comm-bg > img { object-fit: cover; object-position: center 45%; }
    .fx-slot.fxm-comm-bg::after {
        content: ""; position: absolute; inset: 0;
        background: linear-gradient(180deg, rgba(6, 20, 58, .97) 0%, rgba(6, 20, 58, .9) 20%, rgba(6, 20, 58, .45) 42%, rgba(6, 20, 58, .55) 60%, rgba(6, 20, 58, .95) 100%);
    }
    .fxm-comm-card > .fxm-head, .fxm-comm-card > .fxm-comm { position: relative; z-index: 1; }
    .fxm-comm-card .fxm-rows { display: contents; }
    /* Reward winners (members who received each reward) */
    .fxm-sec-head { display: flex; align-items: center; gap: .65rem; margin: .25rem .15rem .6rem; }
    .fxm-win { display: flex; flex-direction: column; gap: .2rem; padding: .95rem 1.05rem; text-decoration: none; color: #ffffff !important; transition: transform .2s ease, box-shadow .2s ease; }
    .fxm-win:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(0, 0, 0, .35), 0 0 0 1px var(--win, #22d3ee); }
    .fxm-win-top { display: flex; align-items: center; gap: .6rem; margin-bottom: .35rem; }
    .fxm-win-ico { width: 40px; height: 40px; flex: 0 0 40px; display: grid; place-items: center; border-radius: 12px; color: var(--win, #22d3ee); background: color-mix(in srgb, var(--win, #22d3ee) 16%, transparent); border: 1px solid color-mix(in srgb, var(--win, #22d3ee) 45%, transparent); }
    .fxm-win-ico svg { width: 22px; height: 22px; }
    .fxm-win-name { font-weight: 700; font-size: 1rem; color: #ffffff; }
    .fxm-win-num { font-size: 2.1rem; font-weight: 800; line-height: 1.05; color: var(--win, #22d3ee); }
    .fxm-win-label { font-size: .85rem; color: #bcd3f5; }
    .fxm-win-foot { display: flex; justify-content: space-between; gap: .5rem; margin-top: .55rem; padding-top: .5rem; border-top: 1px dashed rgba(60, 150, 255, .35); font-size: .8rem; color: #dbe9ff; }
    .fxm-win--stroke { --win: #a78bfa; }
    .fxm-win--reward { --win: #fbbf24; }
    .fxm-win--lottery { --win: #f472b6; }
    .fxm-win--salary { --win: #22d3ee; }
    @media (max-width: 767.98px) {
        .fxm-win { padding: .8rem; }
        .fxm-win-num { font-size: 1.75rem; }
        .fxm-win-name { font-size: .92rem; }
        .fxm-win-foot { flex-direction: column; gap: .1rem; }
    }

    /* Business Overview + Commission Structure in one row */
    .fxm-pair { display: grid; grid-template-columns: 1fr; gap: .85rem; margin-bottom: 1rem; }
    @media (min-width: 992px) {
        .fxm-pair { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: stretch; }
        .fxm-pair .fxm-bo-body { grid-template-columns: 1fr; gap: 0; }
        .fxm-pair .fxm-bo-body .fxm-mini { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; padding: .3rem 1.1rem 1rem; }
        .fxm-pair .fxm-bo-body .fxm-mini div { border-left: 0; border-top: 1px dashed rgba(60, 150, 255, .35); padding: .5rem 0 0; }
        .fxm-pair .fxm-comm-card { min-height: 0; }
        .fxm-pair .fxm-comm-card .fxm-comm { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .6rem; }
        .fxm-pair .fxm-comm-card .fxm-row:first-child { grid-column: 1 / -1; flex-direction: row; justify-content: space-between; padding: .7rem 1.1rem; }
        .fxm-pair .fxm-comm-card .fxm-row:first-child span { min-height: 0; }
        .fxm-pair .fxm-comm-card .fxm-row { padding: .7rem .35rem; }
        .fxm-pair .fxm-comm-card .fxm-row span { font-size: 1rem; min-height: 0; }
        .fxm-pair .fxm-comm-card .fxm-row b { font-size: 1.55rem; }
        .fxm-pair .fxm-comm-card .fxm-row:first-child b { font-size: 1.9rem; }
    }
    .fxm-comm-card .fxm-comm { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .75rem; margin-top: auto; padding: 1rem 1.1rem 1.1rem; }
    .fxm-comm-card .fxm-row {
        flex-direction: column; justify-content: center; gap: .3rem; text-align: center;
        padding: .85rem .5rem; border: 1px solid rgba(34, 211, 238, .55); border-radius: 14px;
        background: rgba(6, 20, 58, .82); backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px);
        box-shadow: 0 6px 18px rgba(0, 0, 0, .35);
    }
    .fxm-comm-card .fxm-row span { font-size: 1.1rem; font-weight: 600; line-height: 1.25; color: #ffffff; letter-spacing: .01em; min-height: 2.5em; display: flex; align-items: center; justify-content: center; }
    .fxm-comm-card .fxm-row b { font-size: 1.9rem; line-height: 1.1; font-weight: 800; color: #22d3ee; text-shadow: 0 0 12px rgba(34, 211, 238, .45); }
    @media (max-width: 767.98px) {
        /* compact card: no empty space above the boxes */
        .fxm-comm-card { min-height: 0; }
        .fxm-comm-card .fxm-comm { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .45rem; margin-top: .25rem; padding: .4rem .9rem .9rem; }
        .fxm-comm-card .fxm-row { padding: .55rem .2rem; gap: .2rem; border-radius: 12px; }
        .fxm-comm-card .fxm-row span { font-size: .82rem; min-height: 0; }
        .fxm-comm-card .fxm-row b { font-size: 1.2rem; }
        .fxm-comm-card .fxm-row:first-child { grid-column: 1 / -1; flex-direction: row; justify-content: space-between; padding: .6rem 1rem; }
        .fxm-comm-card .fxm-row:first-child span { font-size: 1rem; }
        .fxm-comm-card .fxm-row:first-child b { font-size: 1.6rem; }
        /* background: hide the picture's own title, even darker tint so it doesn't look washed out */
        .fx-slot.fxm-comm-bg > img { height: 130%; transform: translateY(-18%); object-position: center center; }
        .fx-slot.fxm-comm-bg::after { background: linear-gradient(180deg, rgba(6, 20, 58, .95) 0%, rgba(6, 20, 58, .72) 35%, rgba(6, 20, 58, .72) 65%, rgba(6, 20, 58, .95) 100%); }
    }
    .fxm-row {
        display: flex; align-items: center; justify-content: space-between; gap: .75rem;
        padding: .5rem .2rem; border-top: 1px solid rgba(60, 150, 255, .28); font-size: 1rem;
    }
    .fxm-row:first-child { border-top: 0; }
    .fxm-row span { color: #ffffff; }
    .fxm-row b { color: #22d3ee; font-size: 1.1rem; font-weight: 700; }

    /* Slot Packages + Rewards & Pools */
    .fxm-slot-body { position: relative; padding: 0 1.1rem 1rem; min-height: 150px; }
    .fxm-big { font-size: 2.6rem; font-weight: 800; line-height: 1; margin: .35rem 0 .2rem; color: #ffffff; }
    .fxm-sub { color: #bcd3f5; font-size: .95rem; }
    .fxm-slot-art { position: absolute; right: .6rem; bottom: .7rem; width: 46%; height: calc(100% - .7rem); min-height: 0; }
    /* Slot Packages: shopping picture is the card background */
    .fxm-slot-card { display: flex; flex-direction: column; min-height: 260px; }
    .fx-slot.fxm-slot-bg { position: absolute; inset: 0; width: auto; height: auto; border: 0; border-radius: 0; background: #06143a; z-index: 0; pointer-events: none; }
    .fx-slot.fxm-slot-bg.is-loaded { background: #06143a; }
    /* hexagon picture fills the whole card */
    .fx-slot.fxm-slot-bg > img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: center center; }
    .fx-slot.fxm-slot-bg::after { content: ""; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(6, 20, 58, .7) 0%, rgba(6, 20, 58, 0) 30%, rgba(6, 20, 58, 0) 85%, rgba(6, 20, 58, .3) 100%); }
    .fxm-slot-card > .fxm-head, .fxm-slot-card > .fxm-slot-body { position: relative; z-index: 1; }
    .fxm-slot-card .fxm-slot-body { flex: 1; min-height: 0; display: flex; flex-direction: column; gap: .7rem; padding: .1rem 1.1rem 1.1rem; }
    /* summary line: total slots + price range */
    .fxm-slot-sum {
        display: flex; align-items: center; gap: 1rem; padding: .6rem .9rem; border-radius: 14px;
        background: rgba(6, 20, 58, .8); border: 1px solid rgba(34, 211, 238, .5);
        backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px);
    }
    .fxm-slot-total { display: flex; align-items: baseline; gap: .35rem; padding-right: 1rem; border-right: 1px solid rgba(34, 211, 238, .35); }
    .fxm-slot-total b { font-size: 2.4rem; font-weight: 800; line-height: 1; color: #22d3ee; text-shadow: 0 0 12px rgba(34, 211, 238, .45); }
    .fxm-slot-total span { font-size: 1.05rem; font-weight: 700; color: #ffffff; }
    .fxm-slot-meta { font-size: .95rem; line-height: 1.45; color: #dbe9ff; min-width: 0; }
    .fxm-slot-meta b { color: #ffffff; }
    /* every slot with its price */
    .fxm-slot-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .45rem; }
    .fxm-slot-chip {
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .05rem;
        padding: .45rem .25rem; border-radius: 10px; text-align: center;
        background: rgba(6, 20, 58, .78); border: 1px solid rgba(60, 150, 255, .45);
    }
    .fxm-slot-chip span { font-size: .8rem; font-weight: 600; color: #bcd3f5; }
    .fxm-slot-chip b { font-size: 1.12rem; font-weight: 800; line-height: 1.15; color: #ffffff; white-space: nowrap; }
    .fxm-slot-chip.is-open { border-color: rgba(251, 191, 36, .6); }
    .fxm-slot-chip.is-open b { color: #fbbf24; font-size: 1rem; }
    .fxm-slot-card .fxm-head .fx-slot-sm:not(.is-loaded) { display: none; }
    .fxm-slot-card .fxm-title { text-shadow: 0 2px 8px rgba(0, 0, 0, .75); }
    @media (max-width: 767.98px) {
        .fxm-slot-card { min-height: 220px; }
        .fxm-slot-card .fxm-slot-body { padding: .1rem .9rem .9rem; }
        .fxm-slot-sum { gap: .75rem; padding: .55rem .75rem; }
        .fxm-slot-total { padding-right: .75rem; }
        .fxm-slot-total b { font-size: 2rem; }
        .fxm-slot-meta { font-size: .85rem; }
        .fxm-slot-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .fxm-slot-chip.is-open { grid-column: 1 / -1; flex-direction: row; gap: .5rem; }
        .fxm-slot-chip b { font-size: 1.05rem; }
    }
    .fxm-pool { display: grid; grid-template-columns: 78px minmax(0, 1fr); gap: .75rem; padding: 0 1.1rem 1rem; align-items: center; }
    .fxm-pool .fx-slot-lg { min-height: 90px; }
    /* gold trophy as the background of the whole Rewards & Pools card */
    .fx-slot.fxm-pool-bg { position: absolute; inset: 0; width: auto; height: auto; border: 0; border-radius: 0; background: none; z-index: 0; pointer-events: none; }
    .fx-slot.fxm-pool-bg.is-loaded { background: radial-gradient(ellipse at 50% 58%, rgba(251, 191, 36, .16) 0%, rgba(251, 191, 36, .04) 45%, rgba(6, 20, 58, 0) 70%); }
    .fx-slot.fxm-pool-bg > img { position: absolute; left: 50%; top: 56%; width: auto; height: 82%; max-width: 70%; transform: translate(-50%, -50%); object-fit: contain; opacity: .42; filter: brightness(1.15) saturate(1.2) drop-shadow(0 0 24px rgba(251, 191, 36, .4)); }
    .fxm-pool-card > .fxm-head, .fxm-pool-card > .fxm-pool { position: relative; z-index: 1; }
    .fxm-pool-card { display: flex; flex-direction: column; }
    .fxm-pool-card .fxm-pool { grid-template-columns: 1fr; flex: 1; align-items: stretch; }
    .fxm-pool-card .fxm-rows { justify-content: space-evenly; }
    .fxm-pool-card .fxm-row span { text-shadow: 0 1px 6px rgba(0, 0, 0, .7); }

    /* quick action tiles */
    .fxm-tile {
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .4rem;
        padding: .8rem .4rem; min-height: 96px; text-align: center; text-decoration: none;
        font-size: .88rem; font-weight: 600; line-height: 1.15; color: #ffffff !important;
        transition: transform .2s ease, box-shadow .2s ease;
    }
    .fxm-tile:hover { transform: translateY(-3px); box-shadow: inset 0 0 18px rgba(8, 123, 255, .25), 0 0 24px rgba(0, 217, 255, .4); }

    /* phone overrides (kept last so they win over the base rules above) */
    @media (max-width: 575.98px) {
        .fxm-stat { flex-direction: column; align-items: flex-start; gap: .5rem; min-height: 0; padding: .8rem; }
        .fxm-stat .fx-slot:not(.fx-slot-ghost) { width: 44px; height: 44px; }
        .fxm-chart text { font-size: 20px; }
    }
</style>
@endsection
@section('content')
@php
    $adminName = Auth::user()->username ?? 'Admin';
@endphp
<div class="pc-container">
    <div class="pc-content">
        <div class="fx-welcome">
            <span class="fx-welcome-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/></svg></span>
            <div class="fx-welcome-text">
                <span class="fx-welcome-kicker">Welcome Back!</span>
                <h2 class="fx-welcome-name">{{ ucfirst($adminName) }}</h2>
                <span class="fx-welcome-sub">Have a great day ahead!</span>
            </div>
            {{-- Background video (muted, looping) with a dark shade so the text stays readable --}}
            <video class="fx-welcome-video" autoplay muted loop playsinline preload="metadata"
                   poster="{{ URL::to('/') }}/assets/images/admin-welcome-poster.jpg" aria-hidden="true" tabindex="-1">
                <source src="{{ URL::to('/') }}/assets/videos/admin-welcome.mp4" type="video/mp4">
            </video>
            <span class="fx-welcome-shade" aria-hidden="true"></span>
        </div>

        @if(session('success'))
            <div class="fxa-alert ok">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="fxa-alert bad">{{ session('error') }}</div>
        @endif

        @php
            // Every picture below is a reserved slot. Drop the PNG into public/assets/images/admin/ with the same name.
            $fxImg = function ($name) { return URL::to('/') . '/assets/images/admin/' . $name . '.png'; };

            // Business Overview chart (last 7 days). Uses a sample curve when the controller does not send $business_chart.
            $bc = $business_chart ?? [];
            $bcIsSample = empty($bc);
            if ($bcIsSample) {
                // Design-only sample curve (no controller data connected yet). Replace by passing $business_chart from the controller.
                $bc = [
                    ['label' => 'Mon', 'amount' => 50000], ['label' => 'Tue', 'amount' => 98000], ['label' => 'Wed', 'amount' => 99000],
                    ['label' => 'Thu', 'amount' => 80000], ['label' => 'Fri', 'amount' => 120000], ['label' => 'Sat', 'amount' => 140000],
                    ['label' => 'Sun', 'amount' => 158000],
                ];
            }
            $bcVals = array_map(function ($r) { return (float) $r['amount']; }, $bc);
            $bcMax = max($bcVals ?: [0]);
            if ($bcMax > 0) { $bcStep = pow(10, floor(log10($bcMax))); $bcTop = ceil($bcMax / $bcStep) * $bcStep; } else { $bcTop = 100; }
            $bcFmt = function ($n) { return $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K' : (string) round($n); };
            $bcN = count($bc);
            $bcPts = [];
            foreach ($bc as $i => $r) {
                $bcPts[] = [60 + ($bcN > 1 ? $i / ($bcN - 1) : 0) * 560, 190 - ((float) $r['amount'] / $bcTop) * 170, $r['label']];
            }
            $bcLine = implode(' ', array_map(function ($p) { return round($p[0], 1) . ',' . round($p[1], 1); }, $bcPts));
            $bcArea = $bcN ? ($bcLine . ' ' . round(end($bcPts)[0], 1) . ',190 ' . round($bcPts[0][0], 1) . ',190') : '';
        @endphp


        {{-- 1) Four stat cards --}}
        <div class="fxm-grid-4">
            <div class="fxm-card fxm-stat">
                <span class="fx-slot"><img src="{{ $fxImg('stat-members') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
                
								<div class="fxm-stat-body">
                    <p class="fxm-stat-value">{{ number_format($total_member ?? 0) }}</p>
                    <div class="fxm-stat-label">Total Members</div>
                </div>
                <span class="fx-slot fx-slot-ghost"><img src="{{ $fxImg('stat-members-ghost') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
            </div>
            <div class="fxm-card fxm-stat">
                <!-- <span class="fx-slot"><img src="{{ $fxImg('stat-business') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span> -->	
                <span class="fx-slot fx-slot-tile">
                    <img src="{{ URL::to('/') }}/assets/images/admin/buisness.png" alt="Total Business" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()">
                </span>
                <div class="fxm-stat-body">
                    <p class="fxm-stat-value">${{ number_format($total_business ?? 0, 2) }}</p>
                    <div class="fxm-stat-label">Total Business</div>
                </div>
                <span class="fx-slot fx-slot-ghost"><img src="{{ $fxImg('stat-business-ghost') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
            </div>
            <div class="fxm-card fxm-stat">
                <!-- <span class="fx-slot"><img src="{{ $fxImg('stat-income') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span> -->
                <span class="fx-slot fx-slot-tile">
                    <img src="{{ URL::to('/') }}/assets/images/admin/income.png" alt="Total Income" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()">
                </span>
                <div class="fxm-stat-body">
                    <p class="fxm-stat-value">${{ number_format($generate_bonus ?? 0, 2) }}</p>
                    <div class="fxm-stat-label">Total Income Paid</div>
                </div>
                <span class="fx-slot fx-slot-ghost"><img src="{{ $fxImg('stat-income-ghost') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
            </div>
            <div class="fxm-card fxm-stat">
                <!-- <span class="fx-slot"><img src="{{ $fxImg('stat-withdraw') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span> -->
                <span class="fx-slot fx-slot-tile">
                    <img src="{{ URL::to('/') }}/assets/images/admin/withdraw.jpg" alt="Total Withdrawals" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()">
                </span>
                <div class="fxm-stat-body">
                    <p class="fxm-stat-value">${{ number_format($success_w ?? 0, 2) }}</p>
                    <div class="fxm-stat-label">Total Withdrawals</div>
                </div>
                <span class="fx-slot fx-slot-ghost"><img src="{{ $fxImg('stat-withdraw-ghost') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
            </div>
        </div>

        {{-- 2) Business Overview + 3) Commission Structure, side by side --}}
        <div class="fxm-pair">
        <div class="fxm-card">
            <div class="fxm-head">
                <span class="fx-slot fx-slot-sm fx-slot-tile"><img src="{{ URL::to('/') }}/assets/images/admin/buisness.png" alt="Business Overview" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
                <h3 class="fxm-title">Business Overview</h3>
                <span class="fxm-pill" @if($bcIsSample) title="Sample curve for the design. Real data shows once the controller sends $business_chart." @endif>{{ $bcIsSample ? 'Sample data' : 'Last 7 days' }}</span>
            </div>
            <div class="fxm-bo-body">
            <div class="fxm-chart">
                @if($bcN)
                    <svg viewBox="0 0 640 230" role="img" aria-label="Business in the last 7 days">
                        <defs>
                            <linearGradient id="fxmArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0" stop-color="#00d9ff" stop-opacity=".35"/>
                                <stop offset="1" stop-color="#087bff" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        @for($t = 0; $t <= 3; $t++)
                            @php $ty = 190 - ($t / 3) * 170; @endphp
                            <line x1="60" x2="620" y1="{{ $ty }}" y2="{{ $ty }}" stroke="#2f6fd0" stroke-opacity=".28"/>
                            <text x="52" y="{{ $ty + 4 }}" text-anchor="end">{{ $bcFmt($bcTop * $t / 3) }}</text>
                        @endfor
                        @foreach($bcPts as $p)
                            <line x1="{{ round($p[0], 1) }}" x2="{{ round($p[0], 1) }}" y1="20" y2="190" stroke="#2f6fd0" stroke-opacity=".2"/>
                            <text x="{{ round($p[0], 1) }}" y="214" text-anchor="middle">{{ $p[2] }}</text>
                        @endforeach
                        <polygon points="{{ $bcArea }}" fill="url(#fxmArea)"/>
                        <polyline points="{{ $bcLine }}" fill="none" stroke="#22d3ee" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>
                        @foreach($bcPts as $p)
                            <circle cx="{{ round($p[0], 1) }}" cy="{{ round($p[1], 1) }}" r="5" fill="#ffffff" stroke="#22d3ee" stroke-width="2"/>
                        @endforeach
                    </svg>
                @else
                    <div class="fxm-chart-empty">No business data for the last 7 days.</div>
                @endif
            </div>
            <div class="fxm-mini">
                <div><span>Today</span><b>${{ number_format($today_business ?? 0, 2) }}</b></div>
                <div><span>This Week</span><b>${{ number_format($weekly_business ?? 0, 2) }}</b></div>
                <div><span>This Month</span><b>${{ number_format($monthly_business ?? 0, 2) }}</b></div>
            </div>
            </div>
        </div>

        {{-- 3) Commission Structure (static plan values from the Veyrix project report) --}}
        <div class="fxm-card fxm-comm-card">
            <span class="fx-slot fxm-comm-bg"><img src="{{ URL::to('/') }}/assets/images/admin/commision.png" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
            <div class="fxm-head">
                <span class="fx-slot fx-slot-sm"><img src="{{ URL::to('/') }}/assets/images/admin/veyrix-tree.png" alt="Commission Structure" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
                <h3 class="fxm-title">Commission Structure</h3>
                <a class="fxm-pill" href="{{ url('/admin/veyrix-settings') }}">View All &rarr;</a>
            </div>
            <div class="fxm-comm">
                <div class="fxm-rows">
                    {{-- Live values from config/veyrix.php + admin Commission Settings --}}
                    <div class="fxm-row"><span>Direct Commission</span><b>{{ config('veyrix.direct_percent', 40) }}%</b></div>
                    @foreach((array) config('veyrix.level_percents', [1 => 2.5, 2 => 5, 3 => 10, 4 => 20]) as $lvl => $pct)
                        <div class="fxm-row"><span>Level {{ $lvl }}</span><b>{{ $pct }}%</b></div>
                    @endforeach
                </div>
            </div>
        </div>
        </div>
				

        {{-- 3b) Reward winners: how many members received each reward income (all time) --}}
        @php
            $vxWin = $vx_winners ?? [];
            $vxWinCards = [
                'one_stroke' => ['One Stroke', 'Members got One Stroke', 'stroke', '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/>'],
                'weekly_reward' => ['Weekly Reward', 'Members got Weekly Reward', 'reward', '<path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4zM17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/>'],
                'lottery' => ['Lottery', 'Members won Lottery', 'lottery', '<path d="M3 7a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v3a2 2 0 0 0 0 4v3a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-3a2 2 0 0 0 0-4V7z"/><path d="M14 5v14" stroke-dasharray="2 2.5"/>'],
                'salary' => ['Weekly Salary', 'Members got Weekly Salary', 'salary', '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.6"/><path d="M6 12h.01M18 12h.01"/>'],
            ];
        @endphp
        <div class="fxm-sec-head">
            <h3 class="fxm-title">Reward Winners</h3>
            <a class="fxm-pill" href="{{ url('/admin/veyrix-royalty') }}">View All &rarr;</a>
        </div>
        <div class="fxm-grid-4 fxm-win-grid">
            @foreach($vxWinCards as $wType => [$wName, $wLabel, $wTone, $wIcon])
                @php $w = $vxWin[$wType] ?? (object) ['members' => 0, 'payouts' => 0, 'amount' => 0]; @endphp
                <a class="fxm-card fxm-win fxm-win--{{ $wTone }}" href="{{ url('/admin/veyrix-royalty') }}">
                    <div class="fxm-win-top">
                        <span class="fxm-win-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $wIcon !!}</svg></span>
                        <span class="fxm-win-name">{{ $wName }}</span>
                    </div>
                    <div class="fxm-win-num">{{ number_format($w->members) }}</div>
                    <div class="fxm-win-label">{{ $wLabel }}</div>
                    <div class="fxm-win-foot">
                        <span>${{ number_format($w->amount, 2) }} paid</span>
                        <span>{{ number_format($w->payouts) }} {{ $w->payouts === 1 ? 'payout' : 'payouts' }}</span>
                    </div>
                </a>
            @endforeach
        </div>

        {{-- 4) Slot Packages + Rewards & Pools --}}
        <div class="fxm-two">
            <div class="fxm-card fxm-slot-card">
                <span class="fx-slot fxm-slot-bg"><img src="{{ URL::to('/') }}/assets/images/admin/pack.jpg" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
                <div class="fxm-head">
                    <span class="fx-slot fx-slot-sm"><img src="{{ $fxImg('icon-diamond') }}" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
                    <h3 class="fxm-title">Slot Packages</h3>
                    <a class="fxm-pill" href="{{ url('/admin/veyrix-slots') }}">View All &rarr;</a>
                </div>
                @php
                    $vxSlotPrices = (array) config('veyrix.slots', []);
                    $vxOpenEnd = (int) config('veyrix.open_end_slot', count($vxSlotPrices) + 1);
                @endphp
                <div class="fxm-slot-body">
                    <div class="fxm-slot-sum">
                        <div class="fxm-slot-total"><b>{{ count($vxSlotPrices) + 1 }}</b><span>Slots</span></div>
                        <div class="fxm-slot-meta">
                            <div><b>{{ count($vxSlotPrices) }}</b> active slots &middot; ${{ number_format(min($vxSlotPrices ?: [0])) }} to ${{ number_format(max($vxSlotPrices ?: [0])) }}</div>
                            <div>All {{ count($vxSlotPrices) }} together: <b>${{ number_format(array_sum($vxSlotPrices)) }}</b></div>
                        </div>
                    </div>
                    <div class="fxm-slot-grid">
                        @foreach($vxSlotPrices as $sNo => $sAmt)
                            <div class="fxm-slot-chip"><span>Slot {{ $sNo }}</span><b>${{ number_format($sAmt) }}</b></div>
                        @endforeach
                        <div class="fxm-slot-chip is-open"><span>Slot {{ $vxOpenEnd }}</span><b>Open-End</b></div>
                    </div>
                </div>
            </div>
            <div class="fxm-card fxm-pool-card">
                <span class="fx-slot fxm-pool-bg"><img src="{{ URL::to('/') }}/assets/images/admin/rewards-trophy.png?v=2" alt="" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
                <div class="fxm-head">
                    <span class="fx-slot fx-slot-sm"><img src="{{ URL::to('/') }}/assets/images/admin/gift.png" alt="Rewards & Pools" onload="this.parentNode.classList.add('is-loaded')" onerror="this.remove()"></span>
                    <h3 class="fxm-title">Rewards &amp; Pools</h3>
                    @if(!empty($vx_pools))<a class="fxm-pill" href="{{ url('/admin/veyrix-royalty') }}">View All &rarr;</a>@endif
                </div>
                <div class="fxm-pool">
                    <div class="fxm-rows">
                        <div class="fxm-row"><span>Weekly Salary</span><b>${{ number_format($reward_salary_bonus ?? 0, 2) }}</b></div>
                        @if(!empty($vx_pools))
                            <div class="fxm-row"><span>One Stroke</span><b>${{ number_format($vx_pools->one_stroke, 2) }}</b></div>
                            <div class="fxm-row"><span>Weekly Reward</span><b>${{ number_format($vx_pools->weekly_reward, 2) }}</b></div>
                            <div class="fxm-row"><span>Lottery</span><b>${{ number_format($vx_pools->lottery, 2) }}</b></div>
                            <div class="fxm-row"><span>Company Income</span><b>${{ number_format($vx_pools->company, 2) }}</b></div>
                        @else
                            <div class="fxm-row"><span>One Stroke</span><b>&mdash;</b></div>
                            <div class="fxm-row"><span>Weekly Reward</span><b>&mdash;</b></div>
                            <div class="fxm-row"><span>Lottery</span><b>&mdash;</b></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>


        


        <div class="card fx-commission-card mb-3">
            <div class="card-body">
                <div class="fx-comm-head">
                    <div class="fx-comm-title-wrap">
                        <span class="fx-comm-icon"><i class="ti ti-percentage"></i></span>
                        <div>
                            <h3 class="fx-comm-title">Income Paid to Members</h3>
                            <p class="fx-comm-sub">Total credited to member income wallets</p>
                        </div>
                    </div>
                    <a class="fxm-pill" href="{{ url('/admin/veyrix-reports') }}">Reports &rarr;</a>
                </div>
                <div class="fx-comm-stats">
                    <div class="fx-comm-stat">
                        <div class="fx-comm-stat-label">Direct Commission</div>
                        <div class="fx-comm-stat-value">${{ number_format($refer_bonus ?? 0, 2) }}</div>
                    </div>
                    <div class="fx-comm-stat">
                        <div class="fx-comm-stat-label">Level Commission</div>
                        <div class="fx-comm-stat-value">${{ number_format($level_bonus ?? 0, 2) }}</div>
                    </div>
                    <div class="fx-comm-stat">
                        <div class="fx-comm-stat-label">Weekly Salary + Pools</div>
                        <div class="fx-comm-stat-value">${{ number_format($pool_bonus ?? 0, 2) }}</div>
                    </div>
                    <div class="fx-comm-stat is-total">
                        <div class="fx-comm-stat-label">Total Income Generated</div>
                        <div class="fx-comm-stat-value">${{ number_format($generate_bonus ?? 0, 2) }}</div>
                    </div>
                </div>
            </div>
        </div>

        

    </div>
</div>
@endsection