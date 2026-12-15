<style>
.bl-workspace {
    --bl-accent: #145369;
    --bl-accent-dark: #0f3d4e;
    --bl-teal: #1b705f;
    --bl-soft: #eaf4f7;
    --bl-ink: #142739;
    --bl-muted: #506375;
    --bl-line: #d8e3ee;
    --bl-paper: #ffffff;
    max-width: 84rem;
    margin-inline: auto;
}

.bl-hero {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.25rem;
    flex-wrap: wrap;
    margin: .5rem 0 1.15rem;
    padding: clamp(1.15rem, 3vw, 1.9rem);
    border-radius: 1rem;
    background: radial-gradient(circle at 96% 12%, #dff2ec 0%, transparent 45%), linear-gradient(115deg, #e7f3f8 0%, #f5fafc 68%, #edf8f4 100%);
    border: 1px solid #cce0ea;
    box-shadow: 0 .45rem 1.2rem #1427390d;
}

.bl-hero-receivables {
    background: radial-gradient(circle at 96% 12%, #fcefe4 0%, transparent 45%), linear-gradient(115deg, #edf4f9 0%, #f8fafc 68%, #fdf6ee 100%);
    border-color: #d9e3ec;
}

.bl-kicker {
    font-size: .74rem;
    letter-spacing: .09em;
    text-transform: uppercase;
    font-weight: 800;
    color: var(--bl-accent);
    margin-bottom: .25rem;
}

.bl-hero h1 {
    margin: 0 0 .35rem;
    font-size: clamp(1.65rem, 3.8vw, 2.35rem);
    line-height: 1.14;
    color: var(--bl-ink);
}

.bl-hero p {
    margin: 0;
    max-width: 46rem;
    color: var(--bl-muted);
}

.bl-hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: .6rem;
    align-items: center;
}

.bl-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: .45rem;
    margin: 0 0 1rem;
    padding: .35rem;
    background: #fff;
    border: 1px solid var(--bl-line);
    border-radius: .75rem;
    width: fit-content;
    max-width: 100%;
}

.bl-tabs a {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
    padding: .52rem .9rem;
    border-radius: .52rem;
    color: var(--bl-muted);
    text-decoration: none;
    font-weight: 700;
    font-size: .92rem;
    transition: background .15s ease, color .15s ease;
}

.bl-tabs a:hover {
    background: #f1f6fa;
    color: var(--bl-ink);
}

.bl-tabs a[aria-current="page"] {
    background: var(--bl-accent);
    color: #fff;
}

.bl-kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 215px), 1fr));
    gap: .9rem;
    margin-bottom: 1.1rem;
}

.bl-kpi {
    background: var(--bl-paper);
    border: 1px solid var(--bl-line);
    border-top: 3px solid var(--bl-accent);
    border-radius: .85rem;
    padding: 1rem 1.15rem;
    box-shadow: 0 .2rem .75rem #14273908;
}

.bl-kpi--teal { border-top-color: #1b705f; }
.bl-kpi--amber { border-top-color: #b76e14; }
.bl-kpi--rose { border-top-color: #b42b3c; }

.bl-kpi-label {
    font-size: .82rem;
    font-weight: 700;
    color: var(--bl-muted);
    text-transform: uppercase;
    letter-spacing: .04em;
}

.bl-kpi-value {
    display: block;
    margin: .35rem 0 .2rem;
    font-size: clamp(1.3rem, 2.5vw, 1.75rem);
    font-weight: 800;
    letter-spacing: -.025em;
    color: var(--bl-ink);
    font-variant-numeric: tabular-nums;
}

.bl-kpi-note {
    font-size: .82rem;
    color: var(--bl-muted);
}

.bl-panel {
    background: var(--bl-paper);
    border: 1px solid var(--bl-line);
    border-radius: .95rem;
    padding: clamp(.95rem, 2.4vw, 1.45rem);
    box-shadow: 0 .25rem .85rem #14273908;
    margin-bottom: 1rem;
}

.bl-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: .75rem;
    margin-bottom: .9rem;
}

.bl-panel-head h2 {
    margin: 0;
    font-size: 1.14rem;
    color: var(--bl-ink);
}

.bl-filters {
    display: grid;
    grid-template-columns: minmax(12rem, 1.4fr) repeat(3, minmax(9rem, 1fr)) auto auto;
    align-items: end;
    gap: .7rem;
    margin-bottom: 1rem;
}

.bl-field label,
.bl-filters label {
    display: block;
    font-size: .85rem;
    font-weight: 700;
    color: var(--bl-ink);
    margin: 0 0 .35rem;
}

.bl-field input,
.bl-field select,
.bl-field textarea,
.bl-filters input,
.bl-filters select {
    width: 100%;
    box-sizing: border-box;
    min-height: 2.65rem;
    border: 1px solid #9db0c2;
    border-radius: .52rem;
    padding: .5rem .7rem;
    background: #fff;
    color: var(--bl-ink);
    font: inherit;
    margin: 0;
}

.bl-field textarea {
    min-height: 4.75rem;
    resize: vertical;
}

.bl-field small {
    display: block;
    margin-top: .3rem;
    color: var(--bl-muted);
    font-size: .82rem;
}

.bl-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .45rem;
    min-height: 2.65rem;
    padding: .55rem 1rem;
    border-radius: .55rem;
    font-weight: 750;
    text-decoration: none;
    border: 1px solid transparent;
    cursor: pointer;
    background: var(--bl-accent);
    color: #fff;
    white-space: nowrap;
    transition: background .15s ease;
}

.bl-btn:hover { background: var(--bl-accent-dark); }
.bl-btn--teal { background: var(--bl-teal); }
.bl-btn--teal:hover { background: #145447; }
.bl-btn--secondary { background: #eef4f8; color: #163a52; border-color: #cad9e6; }
.bl-btn--secondary:hover { background: #e1ecf4; }
.bl-btn--sm { min-height: 2.05rem; padding: .3rem .68rem; font-size: .84rem; border-radius: .45rem; }

.bl-table-wrap { overflow-x: auto; border: 1px solid var(--bl-line); border-radius: .75rem; }
.bl-table { width: 100%; border-collapse: collapse; min-width: 46rem; font-size: .93rem; }
.bl-table th, .bl-table td { padding: .78rem .85rem; border-bottom: 1px solid var(--bl-line); text-align: left; vertical-align: middle; }
.bl-table th { background: #f3f7fa; color: #3f576d; font-size: .8rem; text-transform: uppercase; letter-spacing: .04em; font-weight: 800; }
.bl-table tbody tr:last-child td { border-bottom: 0; }
.bl-table tbody tr:hover { background: #f8fbfd; }

.bl-num { text-align: right !important; font-variant-numeric: tabular-nums; white-space: nowrap; }
.bl-strong { font-weight: 800; color: var(--bl-ink); }
.bl-sub { display: block; font-size: .8rem; color: var(--bl-muted); margin-top: .15rem; }

.bl-pill { display: inline-flex; align-items: center; gap: .35rem; padding: .24rem .62rem; border-radius: 999px; font-size: .8rem; font-weight: 750; white-space: nowrap; }
.bl-pill--paid { background: #e3f5ec; color: #165f44; }
.bl-pill--partial { background: #fef3dc; color: #8c5209; }
.bl-pill--issued { background: #e8f1fa; color: #184e7c; }
.bl-pill--overdue { background: #fdebed; color: #9c1f31; }
.bl-pill--credit { background: #e3f3f7; color: #12566d; }

.bl-method { display: inline-flex; align-items: center; gap: .4rem; padding: .28rem .65rem; border-radius: .48rem; background: #f1f6fa; border: 1px solid #d7e4ef; color: #163a52; font-size: .84rem; font-weight: 700; white-space: nowrap; }
.bl-method svg { width: .95rem; height: .95rem; flex-shrink: 0; }

.bl-chips { display: flex; flex-wrap: wrap; gap: .3rem; }
.bl-chip { display: inline-block; padding: .18rem .5rem; border-radius: .38rem; background: #eef4f8; border: 1px solid #d4e2ee; font-size: .79rem; font-weight: 700; color: #17496b; }

.bl-progress { height: .42rem; width: 100%; min-width: 5.5rem; border-radius: 999px; background: #e3ecf3; overflow: hidden; margin-top: .32rem; }
.bl-progress > span { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #1b705f, #27947e); transition: width .2s ease; }
.bl-progress--warn > span { background: linear-gradient(90deg, #c27816, #dc8c1e); }

.bl-banner { display: flex; align-items: flex-start; gap: .75rem; padding: .85rem 1rem; border-radius: .75rem; margin-bottom: 1rem; border: 1px solid #bfe0ea; background: #eff8fb; color: #134457; }
.bl-banner--success { border-color: #a9dec7; background: #ecf9f2; color: #17543b; }
.bl-banner--error { border-color: #eab3ba; background: #fff4f5; color: #8f1d2c; }
.bl-banner strong { display: block; margin-bottom: .15rem; }

.bl-entry-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(18rem, .9fr); gap: 1.15rem; align-items: start; }
.bl-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .9rem; }
.bl-wide { grid-column: 1 / -1; }

.bl-summary-card { position: sticky; top: 1rem; background: linear-gradient(180deg, #142b41 0%, #173a52 100%); color: #fff; border-radius: 1rem; padding: 1.25rem; box-shadow: 0 .75rem 1.8rem #1427392b; }
.bl-summary-card h2 { margin: 0 0 .85rem; font-size: 1.08rem; color: #fff; }
.bl-summary-row { display: flex; justify-content: space-between; align-items: baseline; gap: .75rem; padding: .5rem 0; border-bottom: 1px solid #ffffff1f; font-size: .93rem; }
.bl-summary-row:last-of-type { border-bottom: 0; }
.bl-summary-row span { color: #c7dce9; }
.bl-summary-row strong { font-variant-numeric: tabular-nums; font-size: 1.02rem; }
.bl-summary-alert { margin: .8rem 0; padding: .65rem .8rem; border-radius: .55rem; background: #9f2536; color: #fff; font-size: .86rem; font-weight: 650; }
.bl-summary-card .bl-btn { width: 100%; margin-top: .95rem; background: #23967c; min-height: 2.9rem; font-size: .98rem; }
.bl-summary-card .bl-btn:hover { background: #1c7b66; }

.bl-meta-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 185px), 1fr)); gap: .85rem; }
.bl-meta-box { padding: .85rem .95rem; background: #f7fafc; border: 1px solid var(--bl-line); border-radius: .7rem; }
.bl-meta-box span { display: block; font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; color: var(--bl-muted); font-weight: 700; }
.bl-meta-box strong { display: block; margin-top: .22rem; color: var(--bl-ink); font-size: .98rem; word-break: break-word; }

.bl-empty { padding: 2.3rem 1rem; text-align: center; border: 1px dashed #c4d5e4; border-radius: .8rem; background: #fafcfe; }
.bl-empty strong { display: block; font-size: 1.06rem; color: var(--bl-ink); margin-bottom: .3rem; }
.bl-empty p { margin: 0 0 .9rem; color: var(--bl-muted); }

.bl-pagination { display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; margin-top: 1rem; font-size: .9rem; }
.bl-alloc-input { min-width: 8.5rem; text-align: right; font-variant-numeric: tabular-nums; }

.bl-lookup-card { border-left: 4px solid var(--bl-accent); background: linear-gradient(135deg, #ffffff 0%, #f7fbfd 100%); }
.bl-lookup-bar { display: flex; align-items: flex-end; flex-wrap: wrap; gap: .75rem; }
.bl-lookup-bar .bl-field { flex: 1 1 17rem; min-width: 0; }
.bl-lookup-input { font-weight: 700; letter-spacing: .02em; text-transform: uppercase; }
.bl-lookup-feedback { margin-top: .8rem; padding: .68rem .9rem; border-radius: .6rem; font-size: .9rem; font-weight: 600; border: 1px solid transparent; }
.bl-lookup-feedback--ok { background: #ecf9f2; border-color: #a9dec7; color: #17543b; }
.bl-lookup-feedback--error { background: #fff4f5; border-color: #eab3ba; color: #8f1d2c; }
.bl-lookup-summary { margin-top: .9rem; padding: .95rem 1rem; border-radius: .75rem; background: #f2f8fb; border: 1px solid #cce0ea; }
.bl-lookup-summary-head { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .6rem; margin-bottom: .75rem; }
.bl-lookup-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 145px), 1fr)); gap: .65rem; }
.bl-lookup-metric { background: #fff; border: 1px solid var(--bl-line); border-radius: .55rem; padding: .55rem .75rem; }
.bl-lookup-metric span { display: block; font-size: .74rem; text-transform: uppercase; letter-spacing: .04em; color: var(--bl-muted); font-weight: 700; }
.bl-lookup-metric strong { display: block; margin-top: .18rem; color: var(--bl-ink); font-size: .96rem; font-variant-numeric: tabular-nums; }
.bl-lookup-metric--accent { border-color: #9ec9d8; background: #eef7fa; }
.bl-lookup-metric--accent strong { color: var(--bl-accent-dark); }
.bl-table tbody tr.is-loaded-invoice { background: #eaf6fa; outline: 2px solid #2d7d9a; outline-offset: -2px; }

@media (max-width: 980px) {
    .bl-filters, .bl-entry-grid { grid-template-columns: 1fr; }
    .bl-summary-card { position: static; }
}
@media (max-width: 640px) {
    .bl-form-grid { grid-template-columns: 1fr; }
}
@media (prefers-reduced-motion: reduce) {
    .bl-progress > span, .bl-tabs a, .bl-btn { transition: none; }
}
</style>
