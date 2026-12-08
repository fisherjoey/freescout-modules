<style {!! \Helper::cspNonceAttr() !!}>
.rp { --rp-ink: #253540; --rp-ink-2: #566675; --rp-hair: #e1e7ec; --rp-line: #cdd6de; --rp-panel: #f5f8fa; --rp-accent: #0068bd; --rp-created: #257de0; --rp-closed: #f47230; max-width: 1140px; color: var(--rp-ink); padding-bottom: 30px; }
.rp *:focus-visible { outline: 2px solid #0068bd; outline-offset: 2px; }
.rp-page-title { font-size: 24px; font-weight: 600; margin: 22px 0 14px; }
.rp-tabs { margin-bottom: 0; }
.rp-tabs > li > a { font-size: 14px; }
.rp-muted { color: var(--rp-ink-2); font-weight: 400; }

/* Filter bar */
.rp-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 18px; background: var(--rp-panel); border: 1px solid var(--rp-hair); border-top: 0; border-radius: 0 0 4px 4px; padding: 14px 16px; margin: 0 0 6px; }
.rp-field { display: flex; flex-direction: column; margin: 0; min-width: 0; }
.rp-field .form-control { height: 32px; }
.rp-label { display: block; font-size: 12.5px; font-weight: 600; color: var(--rp-ink-2); margin: 0 0 5px; padding: 0; border: 0; line-height: 1.3; }
fieldset.rp-field { border: 0; padding: 0; }
.rp-date { width: 150px; }
.rp-field-mailbox select { min-width: 190px; max-width: 280px; }
.rp-inline { display: flex; align-items: center; gap: 8px; }
.rp-num { width: 80px; }
.rp-submit { flex-direction: row; align-items: center; gap: 12px; }
.rp-submit .btn { height: 32px; padding-left: 16px; padding-right: 16px; font-weight: 600; }
.rp-pending { font-size: 12.5px; color: var(--rp-ink-2); }
.rp-seg { display: inline-flex; border: 1px solid var(--rp-line); border-radius: 4px; background: #fff; overflow: hidden; }
.rp-seg-input { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; pointer-events: none; }
.rp-seg-btn { margin: 0; padding: 0 13px; height: 30px; line-height: 30px; font-size: 13px; font-weight: 400; color: var(--rp-ink); cursor: pointer; white-space: nowrap; border-left: 1px solid var(--rp-line); user-select: none; }
.rp-seg-btn:first-of-type { border-left: 0; }
.rp-seg-btn:hover { background: #eaf2fa; }
.rp-seg-input:checked + .rp-seg-btn { background: var(--rp-accent); color: #fff; font-weight: 600; }
.rp-seg-input:focus-visible + .rp-seg-btn { outline: 2px solid #0068bd; outline-offset: -4px; box-shadow: inset 0 0 0 4px #fff; }

/* Callouts */
.rp-callout { display: flex; gap: 10px; align-items: baseline; padding: 10px 14px; border-radius: 4px; border-left: 3px solid; margin: 14px 0 0; font-size: 13.5px; }
.rp-callout .glyphicon { top: 2px; }
.rp-callout-info { background: #eef5fc; border-color: #0068bd; }
.rp-callout-warn { background: #fff8e6; border-color: #b97a00; }
.rp-callout-warn .glyphicon { color: #8a5a00; }
.rp-callout-info .glyphicon { color: #0068bd; }

/* Report heading */
.rp-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; margin: 24px 0 14px; }
.rp-title { font-size: 20px; font-weight: 600; margin: 0 0 6px; }
.rp-range { font-size: 15px; margin: 0 0 2px; }
.rp-scope { font-size: 13px; color: var(--rp-ink-2); margin: 0; }
.rp-head-actions { display: flex; gap: 8px; flex-shrink: 0; }
.rp-head-actions .btn .glyphicon, .rp-csv .glyphicon { margin-right: 3px; }

/* Stat tiles */
.rp-tiles { list-style: none; padding: 0; margin: 0 0 18px; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; }
.rp-tile { border: 1px solid var(--rp-hair); border-radius: 4px; padding: 13px 16px 12px; background: #fff; display: flex; flex-direction: column; }
.rp-tile-label { font-size: 13px; font-weight: 600; color: var(--rp-ink-2); }
.rp-tile-value { font-size: 28px; font-weight: 600; line-height: 1.2; margin: 4px 0 2px; color: var(--rp-ink); }
.rp-tile-none { font-size: 20px; line-height: 1.68; color: var(--rp-ink-2); }
.rp-unit { font-size: 15px; font-weight: 400; color: var(--rp-ink-2); }
.rp-tile-note { font-size: 12.5px; color: var(--rp-ink-2); line-height: 1.35; }

/* Cards and tables */
.rp-card { border: 1px solid var(--rp-hair); border-radius: 4px; background: #fff; padding: 16px 18px; margin-bottom: 18px; }
.rp-card-head { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; flex-wrap: wrap; margin-bottom: 10px; }
.rp-card-title { font-size: 15px; font-weight: 600; margin: 0; }
.rp-card-note { font-size: 13px; color: var(--rp-ink-2); margin: 0; }
.rp-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.rp-table th { font-size: 12.5px; font-weight: 600; color: var(--rp-ink-2); text-align: left; padding: 6px 10px; border-bottom: 1px solid var(--rp-line); white-space: nowrap; }
.rp-table td { padding: 8px 10px; border-bottom: 1px solid #edf1f4; vertical-align: middle; }
.rp-table tbody tr:last-child td { border-bottom: 0; }
.rp-table tbody tr:hover td { background: #f8fafb; }
.rp-table .rp-n, .rp-table th.rp-n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.rp-table .rp-rank { width: 36px; color: var(--rp-ink-2); font-variant-numeric: tabular-nums; }
.rp-sub { display: block; font-size: 12.5px; color: var(--rp-ink-2); }
.rp-ellipsis { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rp-foot { font-size: 12.5px; color: var(--rp-ink-2); margin: 10px 0 0; max-width: 80ch; }

/* Horizontal bars inside tables */
.rp-bar-cell { display: flex; align-items: center; gap: 8px; min-width: 0; }
.rp-bar { display: inline-block; height: 12px; min-width: 2px; border-radius: 0 3px 3px 0; background: var(--rp-created); flex-shrink: 0; }
.rp-bar-num { font-variant-numeric: tabular-nums; font-weight: 600; min-width: 2ch; }
.rp-bar-zero { color: var(--rp-ink-2); font-weight: 400; }

/* Chips */
.rp-chip { display: inline-flex; align-items: center; gap: 5px; border-radius: 999px; padding: 2px 10px; font-size: 12.5px; font-weight: 600; line-height: 1.5; border: 1px solid transparent; white-space: nowrap; }
.rp-chip .glyphicon { font-size: 11px; top: 0; }
.rp-chip-neutral { background: #eef2f5; color: #34495a; border-color: #dbe3e9; }
.rp-chip-warn { background: #fff4d9; color: #6f4700; border-color: #efd38c; }
.rp-chip-danger { background: #fdecea; color: #9b1f1b; border-color: #f1b7b2; }
.rp-chip-ghost { background: #fff; color: var(--rp-ink-2); border-color: var(--rp-line); font-weight: 400; font-style: normal; }

/* Empty states */
.rp-empty { text-align: center; padding: 34px 20px; color: var(--rp-ink-2); border: 1px dashed var(--rp-line); border-radius: 4px; background: #fbfcfd; }
.rp-empty .glyphicon { font-size: 20px; display: block; margin: 0 auto 8px; color: #8b9aa7; }
.rp-empty strong { display: block; color: var(--rp-ink); font-size: 15px; margin-bottom: 3px; }

/* Chart */
.rp-legend { display: flex; flex-wrap: wrap; gap: 6px 20px; list-style: none; margin: 0; padding: 0; font-size: 13px; }
.rp-legend li { display: inline-flex; align-items: center; gap: 7px; }
.rp-key { display: inline-block; width: 12px; height: 12px; border-radius: 2px; border: 6px solid; box-sizing: border-box; }
.rp-key-created { border-color: var(--rp-created); }
.rp-key-closed { border-color: var(--rp-closed); }
.rp-chart-wrap { position: relative; margin-top: 8px; }
.rp-chart { display: block; width: 100%; height: auto; overflow: visible; font-family: inherit; }
.rp-chart:focus { outline: none; }
.rp-chart:focus-visible { outline: 2px solid #0068bd; outline-offset: 4px; border-radius: 2px; }
.rp-chart .rp-grid { stroke: #e7ebee; stroke-width: 1; shape-rendering: crispEdges; }
.rp-chart .rp-axis { stroke: #b9c3cc; stroke-width: 1; shape-rendering: crispEdges; }
.rp-chart .rp-tick { font-size: 12px; fill: #566675; font-variant-numeric: tabular-nums; }
.rp-chart .rp-c-created { fill: var(--rp-created); }
.rp-chart .rp-c-closed { fill: var(--rp-closed); }
.rp-chart .rp-l-created, .rp-chart .rp-l-closed { fill: none; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
.rp-chart .rp-l-created { stroke: var(--rp-created); }
.rp-chart .rp-l-closed { stroke: var(--rp-closed); }
.rp-chart .rp-band { fill: transparent; }
.rp-chart .rp-band.is-active { fill: #edf2f6; }
.rp-mt { margin-top: 12px; }
.rp-chart .rp-dot { opacity: 0; stroke: #fff; stroke-width: 2; }
.rp-chart .rp-dotg.is-active .rp-dot { opacity: 1; }
.rp-chart .rp-hit { fill: transparent; cursor: default; }
.rp-tip { position: absolute; top: 0; left: 0; z-index: 5; pointer-events: none; background: #fff; border: 1px solid var(--rp-line); border-radius: 4px; box-shadow: 0 4px 14px rgba(37, 53, 64, .14); padding: 8px 11px; font-size: 13px; min-width: 170px; white-space: nowrap; }
.rp-tip[hidden] { display: none; }
.rp-tip-date { font-weight: 600; margin-bottom: 4px; }
.rp-tip-row { display: flex; align-items: center; gap: 7px; }
.rp-tip-row b { margin-left: auto; padding-left: 14px; font-variant-numeric: tabular-nums; }
.rp-chart-help { font-size: 12.5px; color: var(--rp-ink-2); margin: 8px 0 0; }
.rp-toggle { padding: 0; font-size: 13px; }
.rp-toggle .glyphicon { font-size: 10px; margin-right: 3px; transition: transform .15s; }
.rp-toggle[aria-expanded="true"] .glyphicon { transform: rotate(90deg); }
.rp-day-table { max-width: 520px; margin-top: 10px; }
.rp-weekend td:first-child { color: var(--rp-ink-2); }

/* Response times */
.rp-split { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 18px; align-items: start; }
.rp-plain { list-style: none; margin: 0; padding: 0; }
.rp-plain li { padding: 9px 0; border-bottom: 1px solid #edf1f4; font-size: 14px; line-height: 1.45; }
.rp-plain li:last-child { border-bottom: 0; }
.rp-plain b { font-variant-numeric: tabular-nums; }

/* Client files */
.rp-funnel td { padding-top: 7px; padding-bottom: 7px; }
.rp-funnel .rp-stage { width: 32%; }
.rp-funnel .rp-avg { width: 170px; text-align: right; }

/* Client file reports (time in stages, capacity, due dates) */
.rp { --rp-slow: #f47230; --rp-late: #dc3c3d; --rp-week: #fbb315; --rp-month: #84b9f3; --rp-later: #1b64be; --rp-none: #c3cbd2; }
.rp-scroll { overflow-x: auto; }
.rp-mb { margin-bottom: 10px; }
.rp-nowrap { white-space: nowrap; }
.rp-field-help { font-size: 12.5px; color: var(--rp-ink-2); margin: 0 0 8px; align-self: flex-end; }
.rp-tile-text { font-size: 21px; line-height: 1.6; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rp-tile-label .rp-key { margin-right: 6px; vertical-align: -1px; }
.rp-table tbody th.rp-rowhead { font-size: 13.5px; font-weight: 600; color: var(--rp-ink); white-space: normal; padding: 8px 10px; border-bottom: 1px solid #edf1f4; }
.rp-table tbody tr:last-child th.rp-rowhead { border-bottom: 0; }
.rp-table tbody tr:hover th.rp-rowhead { background: #f8fafb; }
.rp-table tbody th.rp-rowhead .rp-chip { margin-left: 6px; }
.rp-dd tfoot th, .rp-dd tfoot td { border-top: 1px solid var(--rp-line); border-bottom: 0; color: var(--rp-ink); padding-top: 8px; }
.rp-chip-slow { background: #fdeee5; color: #8a3a0d; border-color: #f4c3a6; }
.rp-key-slow { border-color: var(--rp-slow); }
.rp-key-whisker { display: inline-block; width: 16px; height: 12px; }
.rp-key-whisker line { stroke: var(--rp-ink); stroke-width: 2; stroke-linecap: round; }
.rp-key-late { border-color: var(--rp-late); }
.rp-key-week { border-color: var(--rp-week); }
.rp-key-month { border-color: var(--rp-month); }
.rp-key-later { border-color: var(--rp-later); }
.rp-key-none { border: 1px solid #9aa6b1; background: repeating-linear-gradient(45deg, #c3cbd2 0 2px, #eef1f4 2px 4px); }
.rp-chart .rp-c-slow { fill: var(--rp-slow); }
.rp-chart .rp-whisker { stroke: var(--rp-ink); stroke-width: 2; stroke-linecap: round; }
.rp-chart .rp-sname { font-size: 13.5px; font-weight: 600; fill: var(--rp-ink); }
.rp-chart .rp-slow-label { font-size: 12px; font-weight: 600; fill: #8a3a0d; }
.rp-chart .rp-sval { font-size: 12.5px; fill: var(--rp-ink-2); font-variant-numeric: tabular-nums; }
.rp-chart .rp-sval-b { font-weight: 600; fill: var(--rp-ink); }
.rp-chart .rp-sval-none { font-style: italic; }
.rp-chart .rp-srow-hit, .rp-chart .rp-hit-show { fill: transparent; }
.rp-chart .rp-srow:hover .rp-srow-hit, .rp-chart .rp-wcol:hover .rp-hit-show { fill: #f1f5f8; }
.rp-chart .rp-peak-label { font-size: 12.5px; font-weight: 600; fill: var(--rp-ink); }
.rp-cap .rp-cap-bar { width: 15%; }
.rp-cap th.rp-n { white-space: normal; max-width: 110px; }
.rp-unassigned th, .rp-unassigned td { background: #fafbfc; border-top: 1px solid var(--rp-line); }
.rp-dd .rp-dd-barcol { width: 26%; min-width: 140px; }
.rp-stack { display: inline-flex; gap: 2px; height: 14px; min-width: 6px; max-width: 100%; vertical-align: middle; }
.rp-stack > span { display: block; min-width: 3px; height: 100%; }
.rp-stack > span:last-child { border-radius: 0 3px 3px 0; }
.rp-seg-late { background: var(--rp-late); }
.rp-seg-week { background: var(--rp-week); }
.rp-seg-month { background: var(--rp-month); }
.rp-seg-later { background: var(--rp-later); }
.rp-seg-none { background: repeating-linear-gradient(45deg, #c3cbd2 0 3px, #eef1f4 3px 6px); }
.rp-callout-tight { margin: 0 0 10px; }
.rp-needs .glyphicon { flex-shrink: 0; }
.rp-needs p { margin: 0 0 6px; }
.rp-needs-list { margin: 0 0 6px; padding-left: 20px; }
.rp-needs-list code { color: var(--rp-ink); background: #fff; border: 1px solid #efd38c; }
.rp-needs-help { color: var(--rp-ink-2); }

@media (max-width: 1100px) {
    .rp-split { grid-template-columns: 1fr; }
    .rp-head { flex-wrap: wrap; align-items: flex-start; }
}
@media (max-width: 1100px) {
    .rp-filters { gap: 12px 14px; }
    .rp-date { width: 136px; }
    .rp-field-mailbox select { min-width: 150px; }
    .rp-seg-btn { padding: 0 10px; }
}

@media print {
    .navbar, .footer, #app > .footer, .rp-tabs, .rp-filters, .rp-head-actions, .rp-toggle, .rp-tip, .rp-chart-help, .rp-pending { display: none !important; }
    body { -webkit-print-color-adjust: exact; print-color-adjust: exact; background: #fff; }
    .rp { max-width: none; width: auto; padding: 0; }
    .rp-page-title { margin-top: 0; font-size: 18px; color: var(--rp-ink-2); }
    .rp-head { margin-top: 6px; }
    .rp a[href]:after { content: none !important; }
    .rp-table-wrap[hidden] { display: block !important; }
    .rp-card, .rp-tile, .rp-tiles, .rp-chart-wrap { break-inside: avoid; page-break-inside: avoid; }
    .rp-tiles { grid-template-columns: repeat(4, 1fr); }
    .rp-table tbody tr:hover td { background: none; }
    .rp-chart .rp-band, .rp-chart .rp-band.is-active { fill: transparent !important; }
    .rp-chart .rp-dot { opacity: 0 !important; }
    .rp-split { grid-template-columns: 1fr 1fr; }
    .rp-card-head .rp-csv { display: none !important; }
    .rp-scroll { overflow: visible; }
    .rp-chart .rp-srow-hit, .rp-chart .rp-hit-show { fill: transparent !important; }
    .rp-unassigned th, .rp-unassigned td { background: none; }
    /* Bootstrap's print CSS clears every background with !important; bars, keys and chips carry meaning, so put them back. */
    .rp .rp-bar { background: var(--rp-created) !important; }
    .rp .rp-seg-late { background: var(--rp-late) !important; }
    .rp .rp-seg-week { background: var(--rp-week) !important; }
    .rp .rp-seg-month { background: var(--rp-month) !important; }
    .rp .rp-seg-later { background: var(--rp-later) !important; }
    .rp .rp-seg-none, .rp .rp-key-none { background: repeating-linear-gradient(45deg, #c3cbd2 0 3px, #eef1f4 3px 6px) !important; }
    .rp .rp-chip-danger { background: #fdecea !important; color: #9b1f1b !important; }
    .rp .rp-chip-warn { background: #fff4d9 !important; color: #6f4700 !important; }
    .rp .rp-chip-neutral { background: #eef2f5 !important; }
    .rp .rp-chip-slow { background: #fdeee5 !important; color: #8a3a0d !important; }
}
</style>
