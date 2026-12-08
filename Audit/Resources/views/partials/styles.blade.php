{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<style {!! \Helper::cspNonceAttr() !!}>
.au { --au-ink: #253540; --au-ink-2: #566675; --au-hair: #e1e7ec; --au-line: #cdd6de; --au-panel: #f5f8fa; --au-accent: #0068bd; --au-danger: #b42318; max-width: 1150px; color: var(--au-ink); padding-bottom: 30px; }
.au *:focus-visible { outline: 2px solid #0068bd; outline-offset: 2px; }
.au-page-title { font-size: 24px; font-weight: 600; margin: 22px 0 14px; }
.au .nav-tabs { margin-bottom: 18px !important; }
.au-setting .au-years-label { font-weight: 400; margin: 0; }
.au-lead { font-size: 13.5px; color: var(--au-ink-2); max-width: 90ch; margin: 0 0 16px; line-height: 1.55; }
.au-muted { color: var(--au-ink-2); }
.au-m0 { margin: 0; }
.au-mt { margin: 12px 0 0; }
.au-mt8 { margin-top: 8px; }
.au-nowrap { white-space: nowrap; }
.au-h { font-size: 16px; font-weight: 600; margin: 0 0 4px; }
.au-sub { font-size: 13px; color: var(--au-ink-2); margin: 0 0 12px; }

/* Filter bar */
.au-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 14px; background: var(--au-panel); border: 1px solid var(--au-hair); border-radius: 4px; padding: 14px 16px; margin: 0 0 16px; }
.au-field { display: flex; flex-direction: column; margin: 0; min-width: 0; }
.au-field .form-control { height: 32px; }
.au-label { display: block; font-size: 12.5px; font-weight: 600; color: var(--au-ink-2); margin: 0 0 5px; }
.au-w-user { width: 170px; }
.au-w-date { width: 142px; }
.au-w-num { width: 100px; }
.au-w-email { width: 200px; }
.au-w-action { width: 120px; }
.au-filter-actions { flex-direction: row; align-items: center; gap: 10px; }
.au-filter-actions .btn-primary { height: 32px; font-weight: 600; padding: 0 16px; }

/* Table toolbar */
.au-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 0 0 8px; }
.au-count { font-size: 13.5px; color: var(--au-ink-2); }
.au-count strong { color: var(--au-ink); }
.au-btn-icon .glyphicon { margin-right: 4px; }

/* Tables */
.au-card { border: 1px solid var(--au-hair); border-radius: 4px; background: #fff; overflow-x: auto; }
.au-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.au-table th { font-size: 12.5px; font-weight: 600; color: var(--au-ink-2); text-align: left; padding: 9px 12px; border-bottom: 1px solid var(--au-line); white-space: nowrap; background: #fafbfc; }
.au-table td { padding: 8px 12px; border-bottom: 1px solid #edf1f4; vertical-align: middle; }
.au-table tbody tr:last-child td { border-bottom: 0; }
.au-table tbody tr:hover td { background: #f8fafb; }
.au-table .au-n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.au-table tfoot th, .au-table tfoot td { border-top: 1px solid var(--au-line); border-bottom: 0; background: #fff; color: var(--au-ink); font-size: 13.5px; }
.au-time { white-space: nowrap; border-bottom: 1px dotted #9aa8b4; cursor: help; text-decoration: none; }
.au-time-sub { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
.au-ip { color: var(--au-ink-2); font-variant-numeric: tabular-nums; white-space: nowrap; }
.au-email { max-width: 230px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.au-detail { display: block; font-size: 12px; color: var(--au-ink-2); }

/* User chip */
.au-user { display: inline-flex; align-items: center; gap: 8px; white-space: nowrap; max-width: 190px; }
.au-user-name { overflow: hidden; text-overflow: ellipsis; }
.au-avatar { flex-shrink: 0; width: 24px; height: 24px; border-radius: 50%; background: #dfe9f3; color: #234a6d; font-size: 10.5px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; letter-spacing: .02em; }

/* Badges */
.au-badge { display: inline-flex; align-items: center; gap: 5px; border-radius: 999px; padding: 1px 9px; font-size: 12.5px; font-weight: 600; line-height: 1.6; border: 1px solid transparent; white-space: nowrap; }
.au-badge .glyphicon { font-size: 10.5px; top: 0; }
.au-badge-cap { text-transform: capitalize; }
.au-badge-neutral { background: #eef2f5; color: #34495a; border-color: #dbe3e9; }
.au-badge-info { background: #e8f1fb; color: #0b4f8a; border-color: #c4dbf2; }
.au-badge-ok { background: #e7f5ea; color: #1d5e2b; border-color: #b9dfc2; }
.au-badge-warn { background: #fff4d9; color: #6f4700; border-color: #efd38c; }
.au-badge-danger { background: #fdecea; color: #9b1f1b; border-color: #f1b7b2; }

/* Pagination */
.au-pager { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 12px; }
.au-pager .pagination { margin: 0; }

/* Empty state */
.au-empty { text-align: center; padding: 34px 20px; color: var(--au-ink-2); }
.au-empty .glyphicon { font-size: 20px; display: block; margin: 0 auto 8px; color: #8b9aa7; }
.au-empty strong { display: block; color: var(--au-ink); font-size: 15px; margin-bottom: 3px; }

/* Settings rows */
.au-setting { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.au-setting .form-control { width: 80px; height: 32px; }
.au-section { margin-top: 28px; }
.au-panel { border: 1px solid var(--au-hair); border-radius: 4px; background: var(--au-panel); padding: 16px 18px; }
.au-help { font-size: 13px; color: var(--au-ink-2); margin: 8px 0 0; }

/* Retention */
.au-explain { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); gap: 18px; align-items: start; }
.au-explain ul { margin: 6px 0 0; padding-left: 18px; font-size: 13.5px; line-height: 1.55; }
.au-explain li { margin-bottom: 4px; }
.au-state { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
.au-off { border: 1px dashed var(--au-line); border-radius: 4px; padding: 26px 20px; text-align: center; color: var(--au-ink-2); margin-top: 18px; background: #fbfcfd; }
.au-off strong { display: block; color: var(--au-ink); font-size: 15px; margin-bottom: 4px; }
.au-split { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 18px; align-items: start; }
.au-card-pad { padding: 16px 18px; }
.au-card-head { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
.au-big { font-size: 28px; font-weight: 600; line-height: 1.2; }

/* Danger zone */
.au-danger { border: 1px solid #efb8b2; border-top: 4px solid var(--au-danger); border-radius: 4px; background: #fff; margin-top: 28px; }
.au-danger-head { padding: 14px 18px 12px; border-bottom: 1px solid #f6d7d3; background: #fff7f6; display: flex; gap: 12px; align-items: flex-start; }
.au-danger-head .glyphicon { color: var(--au-danger); font-size: 18px; top: 3px; }
.au-danger-head h2 { font-size: 16px; font-weight: 600; margin: 0 0 2px; color: #7a1712; }
.au-danger-head p { margin: 0; font-size: 13.5px; color: #5b2a26; }
.au-steps { list-style: none; margin: 0; padding: 6px 18px 4px; counter-reset: au-step; }
.au-step { display: grid; grid-template-columns: 30px minmax(0, 1fr); gap: 12px; padding: 14px 0; border-bottom: 1px solid #f1e3e1; }
.au-step:last-child { border-bottom: 0; }
.au-step-n { width: 26px; height: 26px; border-radius: 50%; border: 1.5px solid #c9837c; color: #7a1712; font-weight: 700; font-size: 13px; display: flex; align-items: center; justify-content: center; }
.au-step h3 { font-size: 14.5px; font-weight: 600; margin: 4px 0 8px; line-height: 1.3; }
.au-step p { margin: 0 0 6px; font-size: 13.5px; line-height: 1.5; }
.au-dry { display: inline-flex; align-items: baseline; gap: 8px; background: #fff7f6; border: 1px solid #f6d7d3; border-radius: 4px; padding: 6px 12px; margin: 2px 0 8px; }
.au-dry strong { font-size: 22px; color: #7a1712; font-variant-numeric: tabular-nums; }
.audit-phrase { font-size: 13.5px; color: #7a1712; background: #fdecea; padding: 2px 6px; border-radius: 3px; white-space: nowrap; user-select: all; }
.au-confirm { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 4px; }
.au-confirm .form-control { width: 200px; height: 34px; font-size: 14px; letter-spacing: .02em; }
.au-confirm .form-control.is-match { border-color: #2f7d3e; box-shadow: 0 0 0 1px #2f7d3e inset; }
.au-match { font-size: 13px; display: inline-flex; align-items: center; gap: 5px; min-height: 20px; }
.au-match.is-ok { color: #1d5e2b; font-weight: 600; }
.au-match.is-no { color: var(--au-ink-2); }
.au-purge-btn { margin-top: 12px; }
.au-purge-btn .btn-danger { font-weight: 600; padding: 7px 16px; }
.au-purge-btn .btn-danger[disabled] { background: #f7e4e2; border-color: #eac3be; color: #8f4a44; opacity: 1; cursor: not-allowed; box-shadow: none; }
.au-check { display: flex; gap: 8px; align-items: flex-start; font-weight: 400; margin: 0; font-size: 13.5px; cursor: pointer; }
.au-check input { margin-top: 3px; }
.au-working { display: none; font-size: 13.5px; color: #7a1712; margin-left: 10px; }
.au-working.is-on { display: inline; }

@media (max-width: 1100px) {
    .au-explain, .au-split { grid-template-columns: 1fr; }
    .au-w-email { width: 170px; }
    .au-w-user { width: 150px; }
    .au-w-date { width: 136px; }
    .au-table th, .au-table td { padding-left: 8px; padding-right: 8px; }
    .au-email { max-width: 190px; }
}
@media print {
    .navbar, .footer, .au-filters, .au .nav-tabs, .au-pager .pagination, .au-btn-icon, .au-danger, .au-setting-form { display: none !important; }
    .au a[href]:after { content: none !important; }
    .au-time-sub { position: static; width: auto; height: auto; clip: auto; display: block; font-size: 11px; }
}
</style>
