<style>
.sales-orders{--so-accent:#164e63;--so-soft:#e7f2f6;--so-ink:#163047;--so-muted:#4d6071;--so-line:#dbe5eb;max-width:82rem;margin:0 auto;color:var(--so-ink)}
.sales-orders .so-hero{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin:.6rem 0 1.1rem;padding:clamp(1.15rem,3vw,2rem);border:1px solid #cfe3ea;border-radius:1rem;background:linear-gradient(112deg,#e2f2f8,#f0f8fa 70%,#eafaef);box-shadow:0 .4rem 1.1rem #1f47670c}
.sales-orders .so-kicker{color:var(--so-accent);font-size:.76rem;letter-spacing:.09em;text-transform:uppercase;font-weight:800}
.sales-orders h1{margin:.25rem 0 .35rem;color:var(--so-ink);font-size:clamp(1.7rem,4vw,2.5rem);line-height:1.12;letter-spacing:-.035em}
.sales-orders .so-hero p,.sales-orders .so-panel-head p{margin:.35rem 0 0;color:var(--so-muted)}
.sales-orders .so-count{display:inline-flex;align-items:center;padding:.55rem .8rem;border:1px solid #c5dce6;border-radius:2rem;background:#ffffffb8;color:var(--so-accent);font-size:.88rem;font-weight:750;white-space:nowrap}
.sales-orders .so-panel{margin:0 0 1rem;padding:clamp(.9rem,2.5vw,1.4rem);border:1px solid var(--so-line);border-radius:.9rem;background:#fff;box-shadow:0 .2rem .75rem #1f476708}
.sales-orders .so-panel-head{display:flex;justify-content:space-between;gap:1rem;align-items:flex-start;margin-bottom:1rem}
.sales-orders .so-panel-head h2{margin:0;color:var(--so-ink);font-size:1.15rem}
.sales-orders .so-table-wrap{max-width:100%;overflow-x:auto;border:1px solid var(--so-line);border-radius:.65rem}
.sales-orders .so-table{width:100%;min-width:39rem;border-collapse:collapse}
.sales-orders .so-table th,.sales-orders .so-table td{padding:.82rem .75rem;border-bottom:1px solid var(--so-line);text-align:left;vertical-align:middle}
.sales-orders .so-table thead th{background:#f3f7fa;color:var(--so-muted);font-size:.84rem;font-weight:750;white-space:nowrap}
.sales-orders .so-table tbody tr:last-child td{border-bottom:0}
.sales-orders .so-table tbody tr:hover{background:#f7fbfd}
.sales-orders .so-table tfoot th{background:#f8fafc;border-top:1px solid var(--so-line);border-bottom:0}
.sales-orders .so-number{text-align:right!important;font-variant-numeric:tabular-nums;white-space:nowrap}
.sales-orders .so-number span,.sales-orders .so-secondary{color:var(--so-muted);font-size:.86rem}
.sales-orders .so-order-link{display:inline-flex;flex-direction:column;gap:.16rem;color:var(--so-accent);font-weight:750;text-decoration:none}
.sales-orders .so-order-link:hover{text-decoration:underline}
.sales-orders .so-order-link small,.sales-orders .so-secondary{font-weight:500}
.sales-orders .so-product-name{display:block;font-weight:700}
.sales-orders .so-status{display:inline-flex;align-items:center;padding:.25rem .65rem;border-radius:2rem;background:#edf1f5;color:#475569;font-size:.82rem;font-weight:750;white-space:nowrap}
.sales-orders .so-status.is-info{background:#e8f2fd;color:#225b91}.sales-orders .so-status.is-warning{background:#fff3d6;color:#81550a}.sales-orders .so-status.is-success{background:#e4f5eb;color:#1e6548}.sales-orders .so-status.is-muted{background:#eef1f5;color:#475569}.sales-orders .so-status.is-draft{background:#edf1f5;color:#475569}
.sales-orders .so-empty{padding:2.6rem 1rem;text-align:center;border:1px dashed var(--so-line);border-radius:.75rem;background:#fbfdfe}
.sales-orders .so-empty h3{margin:.55rem 0 .3rem;font-size:1.1rem}.sales-orders .so-empty p{margin:.2rem 0 1rem;color:var(--so-muted)}
.sales-orders .so-empty-icon{display:inline-grid;place-items:center;width:3rem;height:3rem;border-radius:.8rem;background:var(--so-soft);color:var(--so-accent);font-size:1.45rem}
.sales-orders .so-button{display:inline-flex;align-items:center;justify-content:center;min-height:2.55rem;padding:.58rem .9rem;border:1px solid transparent;border-radius:.52rem;background:var(--so-accent);color:#fff;font:inherit;font-weight:750;text-decoration:none;cursor:pointer}
.sales-orders .so-button:hover{filter:brightness(.94)}.sales-orders .so-button.is-secondary{border-color:#bdd0dc;background:#fff;color:var(--so-accent)}.sales-orders .so-button.is-danger{background:#a12d32}
.sales-orders .so-pagination{margin-top:1rem}.sales-orders .so-breadcrumb{display:flex;gap:.55rem;align-items:center;margin:0 0 .8rem;color:var(--so-muted);font-size:.9rem}.sales-orders .so-breadcrumb a{color:var(--so-accent);font-weight:700;text-decoration:none}
.sales-orders .so-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,205px),1fr));gap:.7rem;margin-bottom:1rem}
.sales-orders .so-summary-card{display:grid;gap:.25rem;min-width:0;padding:1rem;border:1px solid var(--so-line);border-radius:.75rem;background:#fff;box-shadow:0 .2rem .75rem #1f476708}
.sales-orders .so-summary-card>span{color:var(--so-muted);font-size:.82rem;font-weight:750}.sales-orders .so-summary-card strong{overflow-wrap:anywhere}.sales-orders .so-summary-card small{color:var(--so-muted)}
.sales-orders .so-actions{display:flex;align-items:flex-start;gap:.8rem;flex-wrap:wrap}.sales-orders .so-actions form{margin:0}.sales-orders .so-cancel-form{display:grid;grid-template-columns:minmax(14rem,1fr) auto;align-items:end;gap:.55rem;flex:1 1 25rem}.sales-orders .so-cancel-form label{grid-column:1/-1;margin:0;font-size:.88rem;font-weight:700}.sales-orders .so-cancel-form input{width:100%;min-height:2.55rem;padding:.55rem .7rem;border:1px solid #a8b8c4;border-radius:.48rem;font:inherit}.sales-orders .so-field-error{grid-column:1/-1;color:#a12d32}.sales-orders .so-alert{margin:0 0 1rem;padding:.8rem 1rem;border:1px solid;border-radius:.6rem}.sales-orders .so-alert.is-success{border-color:#b7dfc7;background:#effaf3;color:#205c3a}.sales-orders .so-alert.is-error{border-color:#e5b7b7;background:#fff4f3;color:#90272a}
.sales-orders .so-empty-row{padding:1.5rem!important;text-align:center!important;color:var(--so-muted)}
.sales-orders :focus-visible{outline:3px solid #308cab;outline-offset:3px}
@media(max-width:650px){.sales-orders .so-detail-hero{align-items:flex-start}.sales-orders .so-cancel-form{grid-template-columns:1fr}.sales-orders .so-cancel-form label,.sales-orders .so-field-error{grid-column:auto}.sales-orders .so-table{min-width:34rem}}
</style>
