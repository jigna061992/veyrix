@include('users.veyrix.partials.styles')
<style>
    /* ===== Veyrix admin extras ===== */
    .vx-filters { display: flex; flex-wrap: wrap; gap: .5rem; align-items: flex-end; margin-bottom: 1rem; }
    .vx-filters label { display: block; color: #9bb5d9; font-size: .7rem; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; margin-bottom: .2rem; }
    .vx-input, .vx-select {
        min-width: 140px; padding: .45rem .7rem; border-radius: 10px; font-size: .85rem;
        background: #08152F !important; color: #DCE8F7 !important; border: 1px solid rgba(56, 189, 248, .35) !important;
    }
    .vx-input:focus, .vx-select:focus { outline: none; border-color: #00D9FF !important; box-shadow: 0 0 0 3px rgba(0, 217, 255, .15); }
    .vx-flash { padding: .8rem 1rem; border-radius: 12px; margin-bottom: 1rem; font-size: .88rem; font-weight: 600; }
    .vx-flash-ok { background: rgba(0, 217, 154, .12); border: 1px solid rgba(0, 217, 154, .45); color: #7ff0c8; }
    .vx-flash-error { background: rgba(255, 132, 148, .12); border: 1px solid rgba(255, 132, 148, .45); color: #ffb3bd; }
    .vx-member { color: #DCE8F7 !important; text-decoration: none; font-weight: 700; }
    .vx-member small { display: block; color: #8298B5; font-weight: 500; font-size: .7rem; }
    .vx-member:hover { color: #00D9FF !important; }
    .vx-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
    .vx-grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; }
    @media (max-width: 991.98px) { .vx-grid-2, .vx-grid-3 { grid-template-columns: 1fr; } }
    .vx-grid-2 > .vx-card, .vx-grid-3 > .vx-card { margin-bottom: 0; }
    .vx-chart { width: 100%; height: 200px; }
    .vx-chart .bar { fill: url(#vxBarGrad); }
    .vx-chart text { fill: #8298B5; font-size: 10px; }
    .vx-pagination nav { margin-top: .8rem; }
    .vx-table tfoot td { padding: .75rem .8rem; border-top: 1px solid rgba(56, 189, 248, .35); font-weight: 800; color: #fff; font-size: .82rem; }
    .pc-content.vx-page .btn-sm { font-weight: 800; border-radius: 9px; }
</style>
