<style>
    /* ===== Veyrix Slot Module — shared page styles (navy / blue / cyan) ===== */
    .vx-page { color: #eaf6ff; }
    .vx-heading {
        display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem;
        padding: 1rem 1.2rem; margin-bottom: 1rem;
        border: 1px solid rgba(56, 189, 248, .35); border-radius: 16px;
        background: radial-gradient(circle at 0 0, rgba(56, 189, 248, .18), transparent 45%), linear-gradient(135deg, #0b2865, #061747 75%);
        box-shadow: 0 10px 28px rgba(0, 0, 0, .25);
    }
    .vx-title { color: #fff; font-size: 1.35rem; font-weight: 800; margin: 0; }
    .vx-subtitle { color: #9bdfff; font-size: .82rem; margin: .3rem 0 0; }
    .vx-chip {
        display: inline-flex; align-items: center; gap: .4rem; padding: .45rem .8rem;
        border: 1px solid rgba(56, 189, 248, .4); border-radius: 999px; background: rgba(56, 189, 248, .1);
        color: #7dd3fc; font-size: .78rem; font-weight: 800; white-space: nowrap;
    }
    .vx-card {
        border: 1px solid rgba(56, 189, 248, .28); border-radius: 16px;
        background: linear-gradient(145deg, rgba(13, 39, 91, .98), rgba(6, 23, 71, .98));
        box-shadow: 0 12px 30px rgba(0, 0, 0, .22); padding: 1.1rem; margin-bottom: 1rem;
    }
    .vx-section-head { display: flex; align-items: center; gap: .75rem; margin-bottom: 1rem; }
    .vx-section-icon {
        width: 40px; height: 40px; flex: 0 0 40px; display: inline-flex; align-items: center; justify-content: center;
        border-radius: 12px; background: rgba(56, 189, 248, .15); border: 1px solid rgba(56, 189, 248, .35); color: #38bdf8; font-size: 1.3rem;
    }
    .vx-section-title { color: #fff; font-size: 1.02rem; font-weight: 800; margin: 0; }
    .vx-section-sub { color: #9bb5d9; font-size: .76rem; margin: .15rem 0 0; }

    /* Commission rule strip */
    .vx-rules { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: .6rem; }
    .vx-rule { padding: .7rem .6rem; border-radius: 12px; text-align: center; background: rgba(5, 11, 32, .45); border: 1px solid rgba(56, 189, 248, .22); }
    .vx-rule b { display: block; color: #fff; font-size: 1.15rem; font-weight: 800; }
    .vx-rule span { color: #9bb5d9; font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; font-weight: 700; }
    @media (max-width: 767.98px) { .vx-rules { grid-template-columns: repeat(3, minmax(0, 1fr)); } }

    /* Data table */
    .vx-table-wrap { width: 100%; overflow-x: auto; border: 1px solid rgba(56, 189, 248, .2); border-radius: 12px; }
    .vx-table { width: 100%; min-width: 720px; margin: 0; border-collapse: separate; border-spacing: 0; color: #eaf6ff; }
    .vx-table thead th {
        padding: .8rem; background: rgba(56, 189, 248, .12); border-bottom: 1px solid rgba(56, 189, 248, .35);
        color: #7dd3fc; font-size: .7rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; white-space: nowrap;
    }
    .vx-table tbody td { padding: .75rem .8rem; border-bottom: 1px solid rgba(56, 189, 248, .12); font-size: .82rem; vertical-align: middle; }
    .vx-table tbody tr:last-child td { border-bottom: 0; }
    .vx-empty { padding: 2rem 1rem; text-align: center; color: #9bb5d9; }
    .vx-empty i { display: block; font-size: 2rem; color: #38bdf8; margin-bottom: .5rem; }
    .vx-badge { display: inline-block; padding: .2rem .55rem; border-radius: 999px; font-size: .68rem; font-weight: 800; letter-spacing: .03em; }
    .vx-badge-direct { background: rgba(0, 217, 154, .14); color: #00D99A; border: 1px solid rgba(0, 217, 154, .35); }
    .vx-badge-level { background: rgba(8, 123, 255, .18); color: #7dd3fc; border: 1px solid rgba(56, 189, 248, .4); }
    .vx-badge-rebirth { background: rgba(255, 181, 71, .14); color: #FFB547; border: 1px solid rgba(255, 181, 71, .35); }
    .vx-badge-company { background: rgba(130, 152, 181, .14); color: #b6c6dc; border: 1px solid rgba(130, 152, 181, .35); }
    .vx-link { color: #38bdf8 !important; text-decoration: none; }
    .vx-link:hover { color: #fff !important; }
    .vx-badge-win { background: rgba(255, 215, 0, .14); color: #FFD54A; border: 1px solid rgba(255, 215, 0, .4); }
    .vx-badge-off { background: rgba(255, 132, 148, .12); color: #FF8494; border: 1px solid rgba(255, 132, 148, .35); }

    /* Tabs */
    .vx-tabs { display: flex; flex-wrap: wrap; gap: .5rem; }
    .vx-tab { padding: .45rem .9rem; border-radius: 999px; font-size: .8rem; font-weight: 800; color: #9bb5d9 !important; text-decoration: none; border: 1px solid rgba(56, 189, 248, .25); background: rgba(8, 21, 47, .55); }
    .vx-tab:hover { color: #fff !important; border-color: rgba(0, 217, 255, .6); }
    .vx-tab.active { color: #fff !important; background: linear-gradient(135deg, #087BFF, #00D9FF); border-color: transparent; }

    /* Stat tiles */
    .vx-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .8rem; margin-bottom: 1rem; }
    .vx-stats.vx-stats-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    @media (max-width: 991.98px) { .vx-stats, .vx-stats.vx-stats-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; } }
    .vx-stat { padding: .95rem 1rem; border-radius: 16px; border: 1px solid rgba(56, 189, 248, .25); background: linear-gradient(150deg, #0b2865, #061747 70%); }
    .vx-stat span { display: block; color: #9bb5d9; font-size: .74rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; }
    .vx-stat b { display: block; color: #fff; font-size: 1.55rem; font-weight: 800; line-height: 1.2; margin-top: .2rem; }
    .vx-stat small { color: #7dd3fc; font-size: .74rem; }
    @media (max-width: 575.98px) { .vx-stat b { font-size: 1.3rem; } }

    /* Progress bar */
    .vx-bar { height: 8px; border-radius: 99px; background: rgba(255, 255, 255, .08); overflow: hidden; }
    .vx-bar > span { display: block; height: 100%; background: linear-gradient(90deg, #087BFF, #00D9FF); }
    .vx-bar.vx-bar-gold > span { background: linear-gradient(90deg, #FFB547, #FFD54A); }

    /* Rule / info list */
    .vx-info { display: grid; gap: .5rem; margin: 0; padding: 0; list-style: none; }
    .vx-info li { display: flex; gap: .6rem; color: #c7d7ec; font-size: .85rem; line-height: 1.45; }
    .vx-info li i { color: #38bdf8; font-size: 1.05rem; margin-top: .1rem; }
    .vx-note { padding: .75rem .9rem; border-radius: 12px; background: rgba(255, 181, 71, .1); border: 1px solid rgba(255, 181, 71, .35); color: #FFD8A0; font-size: .82rem; }
    .vx-form-input { width: 100%; padding: .6rem .8rem; border-radius: 10px; background: #08152F !important; color: #DCE8F7 !important; border: 1px solid rgba(56, 189, 248, .35) !important; font-size: 1.05rem; font-weight: 700; }
    .vx-kv { display: flex; justify-content: space-between; gap: 1rem; padding: .5rem 0; border-bottom: 1px dashed rgba(56, 189, 248, .18); font-size: .88rem; }
    .vx-kv:last-child { border-bottom: 0; }
    .vx-kv span { color: #9bb5d9; }
    .vx-kv b { color: #fff; text-align: right; }
</style>
