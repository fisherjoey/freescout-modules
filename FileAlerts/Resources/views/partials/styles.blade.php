{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<style {!! \Helper::cspNonceAttr() !!}>
.fa { --fa-ink: #253540; --fa-ink-2: #566675; --fa-hair: #e1e7ec; --fa-line: #cdd6de; --fa-panel: #f5f8fa; --fa-accent: #0068bd; max-width: 1150px; color: var(--fa-ink); padding-bottom: 30px; }
.fa *:focus-visible { outline: 2px solid #0068bd; outline-offset: 2px; }
.fa-page-title { font-size: 24px; font-weight: 600; margin: 22px 0 6px; }
.fa-lead { font-size: 13.5px; color: var(--fa-ink-2); max-width: 90ch; margin: 0 0 18px; line-height: 1.55; }
.fa-h { font-size: 16px; font-weight: 600; margin: 0 0 4px; }
.fa-sub { font-size: 13px; color: var(--fa-ink-2); margin: 0 0 12px; line-height: 1.5; }
.fa-muted { color: var(--fa-ink-2); }
.fa-help { font-size: 12.5px; color: var(--fa-ink-2); margin: 6px 0 0; line-height: 1.45; }
.fa-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 18px; align-items: stretch; }
.fa-panel { border: 1px solid var(--fa-hair); border-radius: 4px; background: var(--fa-panel); padding: 16px 18px; }
.fa-card { border: 1px solid var(--fa-hair); border-radius: 4px; background: #fff; }
.fa-card-pad { padding: 16px 18px; }
.fa-section { margin-top: 22px; }
.fa-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 8px; }
.fa-switch { display: flex; gap: 10px; align-items: flex-start; font-weight: 400; margin: 10px 0 0; font-size: 13.5px; cursor: pointer; line-height: 1.45; }
.fa-switch input { margin-top: 3px; width: 16px; height: 16px; flex-shrink: 0; }
.fa-switch strong { display: block; font-weight: 600; }
.fa-fields { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px 14px; margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--fa-hair); }
.fa-field { display: flex; flex-direction: column; margin: 0; }
.fa-label { display: block; font-size: 12.5px; font-weight: 600; color: var(--fa-ink-2); margin: 0 0 5px; }
.fa-field .form-control { height: 32px; }
.fa-w-time { width: 96px; }
.fa-w-tz { width: 230px; }
.fa-w-days { width: 90px; }
.fa-w-mailbox { width: 340px; max-width: 100%; }
.fa-fields-flat { margin-top: 4px; padding-top: 0; border-top: 0; }

.fa-inline { display: flex; align-items: center; gap: 8px; }
.fa-badge { display: inline-flex; align-items: center; gap: 5px; border-radius: 999px; padding: 1px 9px; font-size: 12.5px; font-weight: 600; line-height: 1.6; border: 1px solid transparent; white-space: nowrap; }
.fa-badge-on { background: #e7f5ea; color: #1d5e2b; border-color: #b9dfc2; }
.fa-badge-off { background: #eef2f5; color: #34495a; border-color: #dbe3e9; }
.fa-badge-warn { background: #fff4d9; color: #6f4700; border-color: #efd38c; }
.fa-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.fa-table th { font-size: 12.5px; font-weight: 600; color: var(--fa-ink-2); text-align: left; padding: 9px 12px; border-bottom: 1px solid var(--fa-line); background: #fafbfc; white-space: nowrap; }
.fa-table td { padding: 7px 12px; border-bottom: 1px solid #edf1f4; vertical-align: middle; }
.fa-table tbody tr:last-child td { border-bottom: 0; }
.fa-table .form-control { width: 90px; height: 30px; display: inline-block; }
.fa-table label { margin: 0; font-weight: 400; }
.fa-stage-card { max-width: 620px; }
.fa-actions { display: flex; align-items: center; gap: 12px; margin-top: 16px; }
.fa-actions .btn-primary { font-weight: 600; padding: 6px 18px; }
.fa-note { border: 1px solid #efd38c; background: #fffaf0; color: #5c3d00; border-radius: 4px; padding: 10px 14px; font-size: 13.5px; margin: 0 0 16px; }
.fa-split { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); gap: 18px; align-items: start; }
.fa-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin: 10px 0 8px; }
.fa-stat { border: 1px solid var(--fa-hair); border-radius: 4px; padding: 8px 10px; background: #fafbfc; }
.fa-stat b { display: block; font-size: 22px; font-weight: 600; line-height: 1.2; font-variant-numeric: tabular-nums; }
.fa-stat span { font-size: 12.5px; color: var(--fa-ink-2); }
.fa-reasons { margin: 6px 0 0; padding-left: 18px; font-size: 13px; line-height: 1.55; }
.fa .fa-note.fa-m0 { margin: 0; }
.fa-empty { color: var(--fa-ink-2); font-size: 13.5px; padding: 6px 0; }
@media (max-width: 1000px) {
    .fa-grid, .fa-split { grid-template-columns: 1fr; }
}
</style>
