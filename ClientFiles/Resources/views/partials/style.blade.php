{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Shared styles for every Client Files screen. Printed once per page. --}}
@if (\Modules\ClientFiles\Http\Controllers\ClientFilesController::once('css'))
<style {!! \Helper::cspNonceAttr() !!}>
/* Colours follow FreeScout's own palette: ink #253540, muted #5f6d7a, lines #dfe5ea, blue #0078d7. */
.cf-ui { color: #253540; }
.cf-ui [hidden], .cf-ui[hidden] { display: none !important; }
.cf-ui .cf-muted { color: #5f6d7a; }
.cf-ui .cf-small { font-size: 12px; }
.cf-ui .cf-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
.cf-ui button:focus-visible, .cf-ui a:focus-visible, .cf-ui select:focus-visible, .cf-ui input:focus-visible, .cf-ui summary:focus-visible, .cf-ui textarea:focus-visible {
    outline: 2px solid #0078d7; outline-offset: 2px; box-shadow: none;
}
.cf-ui .glyphicon { top: 2px; }
.cf-ui .form-control::placeholder { color: #6b7785; }

/* Chips: one shape for every status label in the module. */
.cf-chip { display: inline-flex; align-items: center; gap: 4px; height: 22px; padding: 0 8px; border: 1px solid transparent; border-radius: 11px; font-size: 12px; font-weight: 600; line-height: 1; white-space: nowrap; vertical-align: middle; max-width: 100%; }
.cf-chip > .cf-chip-text { overflow: hidden; text-overflow: ellipsis; }
.cf-chip .glyphicon { top: 0; font-size: 10px; }
.cf-chip-neutral { background: #eef1f4; color: #3d4b57; }
.cf-chip-outline { background: #fff; border-color: #d6dde3; color: #3d4b57; }
.cf-chip-blue { background: #e8f2fc; border-color: #c3dcf5; color: #0b5cad; }
.cf-chip-amber { background: #fff4d6; border-color: #f2d27f; color: #6f4800; }
.cf-chip-red { background: #fdecef; border-color: #f4bfca; color: #9f1230; }
.cf-chip-green { background: #e5f4ee; border-color: #b6dfcd; color: #00603f; }

/* Owner: initials in a circle, then the name. */
.cf-owner { display: inline-flex; align-items: center; gap: 6px; min-width: 0; }
.cf-avatar { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 50%; background: #deecf9; color: #0b5cad; font-size: 10px; font-weight: 700; letter-spacing: .02em; }
.cf-avatar-sm { width: 20px; height: 20px; font-size: 9px; }
.cf-avatar-none { background: #fff; border: 1px dashed #93a1af; color: #5f6d7a; }
.cf-avatar-none .glyphicon { top: 0; font-size: 10px; }
.cf-owner-name { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cf-owner-none .cf-owner-name { font-weight: 400; color: #5f6d7a; }

/* Quiet buttons */
.cf-link-btn { background: none; border: 0; padding: 2px 4px; color: #0068be; font-size: 13px; cursor: pointer; border-radius: 3px; }
.cf-link-btn:hover { color: #004f91; text-decoration: underline; }
.cf-icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: 0; border-radius: 4px; color: #5f6d7a; cursor: pointer; }
.cf-icon-btn:hover { background: #eef1f4; color: #9f1230; }
.cf-icon-btn .glyphicon { top: 0; font-size: 11px; }

/* Toast for saved changes, undo and errors. Same look as FreeScout's floating alerts. */
.cf-toast { position: fixed; top: 16px; left: 50%; transform: translateX(-50%); z-index: 1100; display: flex; align-items: center; gap: 12px; max-width: 520px; min-width: 260px; padding: 9px 10px 9px 14px; background: #fff; color: #253540; font-size: 14px; border-top: 4px solid #009272; border-radius: 4px; box-shadow: 0 2px 22px rgba(18, 51, 76, .18); }
.cf-toast[hidden] { display: none; }
.cf-toast-error { border-top-color: #e11d48; }
.cf-toast-msg { flex: 1; overflow-wrap: anywhere; }
.cf-toast .cf-link-btn { font-weight: 600; font-size: 14px; }
@media (prefers-reduced-motion: no-preference) {
    .cf-toast { animation: cf-toast-in .18s ease-out; }
    @keyframes cf-toast-in { from { opacity: 0; transform: translate(-50%, -6px); } to { opacity: 1; transform: translate(-50%, 0); } }
}

/* ---------- Bar under the conversation subject ---------- */
.cf-bar { margin: 6px 20px 14px; background: #fff; border: 1px solid #dfe5ea; border-radius: 6px; font-size: 13px; line-height: 1.4; }
.cf-bar-row { display: flex; align-items: center; flex-wrap: wrap; gap: 6px 12px; padding: 8px 14px; min-height: 44px; }
.cf-bar-row + .cf-bar-row, .cf-bar-row + details, .cf-bar details + details { border-top: 1px solid #eef1f4; }
.cf-bar-head { padding-top: 9px; padding-bottom: 9px; }
.cf-file-id { display: inline-flex; align-items: center; gap: 8px; min-width: 0; }
.cf-file-id > .glyphicon { color: #5f6d7a; top: 0; }
.cf-file-name { font-size: 15px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 260px; }
.cf-bar select.cf-file-pick { height: 30px; max-width: 280px; padding: 0 6px; font-size: 14px; font-weight: 600; color: #253540; background: #fff; border: 1px solid #c9d2da; border-radius: 4px; }
.cf-bar .cf-household { max-width: 240px; }
.cf-bar-push { margin-left: auto; display: inline-flex; align-items: center; gap: 10px; }
.cf-bar .btn-take { min-width: 84px; }
.cf-bar-stage { gap: 6px 10px; }
.cf-field-label { color: #5f6d7a; font-size: 12px; font-weight: 600; }
.cf-bar select.cf-stage { height: 30px; min-width: 170px; max-width: 220px; padding: 0 6px; font-size: 13px; color: #253540; background: #fff; border: 1px solid #c9d2da; border-radius: 4px; }
.cf-steps { display: flex; gap: 3px; flex: 1 1 160px; max-width: 300px; min-width: 120px; }
.cf-step { flex: 1; height: 6px; border-radius: 3px; background: #e3e8eb; }
.cf-step.is-done { background: #9cc6ee; }
.cf-step.is-current { background: #0078d7; }
.cf-step-text { color: #5f6d7a; font-size: 12px; white-space: nowrap; }
.cf-bar-meta { gap: 6px 18px; min-height: 42px; padding-top: 6px; padding-bottom: 6px; }
.cf-due { display: inline-flex; align-items: center; flex-wrap: wrap; gap: 6px 8px; }
.cf-bar input.cf-due-input { width: 150px; height: 30px; padding: 2px 6px; font-size: 13px; border-color: #c9d2da; box-shadow: none; }
.cf-type { display: inline-flex; align-items: center; gap: 8px; }
.cf-bar select.cf-type-pick { height: 30px; min-width: 150px; max-width: 220px; padding: 0 6px; font-size: 13px; color: #253540; background: #fff; border: 1px solid #c9d2da; border-radius: 4px; }
.cf-due[data-state="late"] input.cf-due-input { border-color: #e39aab; }
.cf-due[data-state="soon"] input.cf-due-input { border-color: #e7c25f; }

/* Disclosure rows (checklist, activity) */
.cf-bar details > summary { display: flex; align-items: center; flex-wrap: wrap; gap: 6px 10px; padding: 8px 14px; min-height: 40px; cursor: pointer; list-style: none; outline: none; border-radius: 0 0 6px 6px; }
.cf-bar details > summary::-webkit-details-marker { display: none; }
.cf-bar details > summary:hover { background: #f8fafb; }
.cf-chev { display: inline-block; width: 12px; color: #5f6d7a; font-size: 10px; transition: transform .15s ease; }
.cf-bar details[open] > summary .cf-chev { transform: rotate(90deg); }
.cf-sum-title { font-weight: 600; }
.cf-meter { display: inline-flex; gap: 2px; width: 96px; height: 8px; }
.cf-meter > span { flex: 1; border-radius: 2px; background: #e3e8eb; }
.cf-meter > span.is-received { background: #2e9e6e; }
.cf-meter > span.is-not_needed { background: #b9c3cc; }
.cf-sum-push { margin-left: auto; display: inline-flex; gap: 8px; align-items: center; }
@media (prefers-reduced-motion: no-preference) {
    .cf-bar details[open] > .cf-panel { animation: cf-open .16s ease-out; }
    @keyframes cf-open { from { opacity: 0; transform: translateY(-3px); } to { opacity: 1; transform: none; } }
}
@media (prefers-reduced-motion: reduce) { .cf-chev { transition: none; } }

.cf-panel { padding: 2px 14px 12px 36px; }
.cf-items { list-style: none; margin: 0 0 10px; padding: 0; }
.cf-item { display: grid; grid-template-columns: 16px minmax(0, 1fr) auto auto 26px; align-items: center; gap: 10px; padding: 5px 0; border-bottom: 1px solid #f0f3f5; }
.cf-item-icon { text-align: center; font-size: 12px; }
.cf-item-icon .glyphicon { top: 1px; }
.cf-item.is-outstanding .cf-item-icon { color: #a86b00; }
.cf-item.is-received .cf-item-icon { color: #1f8a5c; }
.cf-item.is-not_needed .cf-item-icon { color: #7b8794; }
.cf-item-label { overflow-wrap: anywhere; }
.cf-item.is-not_needed .cf-item-label { color: #5f6d7a; text-decoration: line-through; text-decoration-color: #93a1af; }
.cf-item-who { color: #5f6d7a; font-size: 12px; white-space: nowrap; }
.cf-seg { display: inline-flex; border: 1px solid #c9d2da; border-radius: 4px; overflow: hidden; background: #fff; }
.cf-seg-btn { border: 0; background: #fff; color: #3d4b57; font-size: 12px; line-height: 1; height: 26px; width: 84px; padding: 0 4px; cursor: pointer; white-space: nowrap; }
.cf-seg-btn + .cf-seg-btn { border-left: 1px solid #c9d2da; }
.cf-seg-btn:hover { background: #f1f4f6; }
.cf-seg-btn:focus-visible { outline: 2px solid #0078d7; outline-offset: -2px; position: relative; z-index: 1; }
.cf-seg-btn[aria-pressed="true"] { font-weight: 700; }
.cf-seg-btn[data-status="outstanding"][aria-pressed="true"] { background: #fff4d6; color: #6f4800; }
.cf-seg-btn[data-status="received"][aria-pressed="true"] { background: #e5f4ee; color: #00603f; }
.cf-seg-btn[data-status="not_needed"][aria-pressed="true"] { background: #e9edf0; color: #253540; }
.cf-seg-btn[disabled] { cursor: wait; }
.cf-empty-note { color: #5f6d7a; margin: 4px 0 10px; }
.cf-add { display: flex; gap: 6px; align-items: center; margin-bottom: 12px; }
.cf-add .form-control { width: 280px; height: 30px; }
.cf-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding-top: 10px; border-top: 1px solid #eef1f4; }
.cf-actions .cf-help { color: #5f6d7a; font-size: 12px; }
.cf-reminder-text { margin-top: 10px; }
.cf-reminder-text textarea { width: 100%; font-size: 12px; margin: 4px 0 6px; }
.cf-latest { color: #5f6d7a; font-size: 12px; flex: 1 1 200px; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cf-activity > summary { min-height: 34px; padding-top: 6px; padding-bottom: 6px; }
.cf-activity .cf-sum-title { font-weight: 600; color: #5f6d7a; font-size: 12px; }
.cf-events { list-style: none; margin: 0; padding: 0 14px 10px 36px; font-size: 12px; }
.cf-events li { display: grid; grid-template-columns: 96px minmax(0, 1fr); gap: 10px; padding: 3px 0; }
.cf-events time { color: #5f6d7a; font-variant-numeric: tabular-nums; white-space: nowrap; }
.cf-new-form { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 14px; background: #f8fafb; border-top: 1px solid #eef1f4; }
.cf-new-form[hidden] { display: none; }
.cf-new-form .form-control { width: 220px; height: 30px; }
.cf-locked, .cf-nofile { color: #3d4b57; }
.cf-locked .glyphicon, .cf-nofile .glyphicon { color: #5f6d7a; top: 0; }

/* ---------- Files board ---------- */
.cf-board { padding: 0 24px 40px; }
.cf-toolbar { position: sticky; top: 0; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; padding: 16px 0 12px; background: #fff; border-bottom: 1px solid #e3e8eb; }
.cf-toolbar h1 { margin: 0 8px 0 0; font-size: 22px; font-weight: 600; }
.cf-toolbar .btn-group .btn { min-width: 84px; }
.cf-search { position: relative; }
.cf-search .glyphicon { position: absolute; left: 9px; top: 9px; color: #5f6d7a; font-size: 12px; }
.cf-search input { width: 230px; padding-left: 28px; height: 30px; }
.cf-sort { display: inline-flex; align-items: center; gap: 6px; margin: 0; }
.cf-sort label { margin: 0; color: #5f6d7a; font-size: 12px; font-weight: 600; }
.cf-sort select { height: 30px; padding: 0 6px; font-size: 13px; color: #253540; background: #fff; border: 1px solid #c9d2da; border-radius: 4px; }
.cf-toolbar-admin { display: flex; gap: 4px; }
.cf-toolbar-away { margin-left: auto; }
.cf-away-panel { margin: 12px 0 4px; padding: 12px 14px; max-width: 980px; background: #fff; border: 1px solid #dfe5ea; border-radius: 6px; }
.cf-away-panel h2 { margin: 0 0 8px; font-size: 15px; font-weight: 700; }
.cf-away-status { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin-bottom: 10px; padding: 8px 10px; background: #fff8e6; border: 1px solid #f2d27f; border-radius: 5px; }
.cf-away-status .glyphicon { color: #6f4800; top: 1px; }
.cf-away-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px 14px; }
.cf-away-field { display: flex; flex-direction: column; gap: 3px; }
.cf-away-field .cf-field-label { margin: 0; }
.cf-away-field .form-control { height: 30px; min-width: 150px; }
.cf-away-actions { display: flex; gap: 4px; padding-bottom: 0; }
.cf-away-help { flex-basis: 100%; margin: 2px 0 0; color: #5f6d7a; font-size: 12px; }
.cf-away-list { margin: 12px 0 0; font-size: 13px; }
.cf-away-list caption { color: #3d4b57; font-weight: 600; font-size: 12px; padding: 0 0 4px; }
.cf-away-chip { height: 20px; font-size: 11px; margin-left: 6px; }
.cf-card-cover { margin-top: 4px; color: #5f6d7a; font-size: 12px; }
.cf-bar .cf-cover { margin-left: auto; white-space: nowrap; }
.cf-bar .cf-cover .glyphicon { top: 1px; font-size: 10px; }
.cf-away-change > summary { cursor: pointer; color: #0068be; font-size: 13px; margin-bottom: 8px; }
.cf-filter-note { color: #5f6d7a; font-size: 12px; min-height: 17px; padding-top: 8px; }
.cf-columns-wrap { position: relative; }
.cf-columns-wrap::after { content: ""; position: absolute; top: 6px; right: 0; bottom: 14px; width: 40px; pointer-events: none; background: linear-gradient(to right, rgba(255,255,255,0), #fff); opacity: 0; transition: opacity .15s; }
.cf-columns-wrap.has-more::after { opacity: 1; }
.cf-columns-hint { color: #5f6d7a; font-size: 12px; margin: -6px 0 6px; }
.cf-columns-hint[hidden] { display: none; }
.cf-columns { display: flex; gap: 12px; align-items: flex-start; overflow-x: auto; padding: 6px 0 14px; scroll-snap-type: x proximity; }
.cf-columns::-webkit-scrollbar { height: 10px; }
.cf-columns::-webkit-scrollbar-thumb { background: #c1cbd4; border-radius: 5px; }
.cf-columns::-webkit-scrollbar-track { background: #f1f3f5; border-radius: 5px; }
.cf-col { flex: 1 1 0; min-width: 214px; max-width: 320px; scroll-snap-align: start; background: #f4f6f8; border: 1px solid #e3e8eb; border-radius: 6px; }
.cf-col-head { padding: 10px 12px 8px; }
.cf-col-title { display: flex; align-items: center; gap: 8px; }
.cf-col-title h2 { margin: 0; font-size: 14px; font-weight: 700; line-height: 1.3; flex: 1; min-width: 0; overflow-wrap: anywhere; }
.cf-col-rule { margin-top: 3px; color: #5f6d7a; font-size: 12px; line-height: 1.35; }
.cf-col-rule .glyphicon { top: 1px; font-size: 10px; margin-right: 3px; }
.cf-board ul.cf-cards { list-style: none; margin: 0; padding: 0 8px 8px; }
.cf-board .list-group-item.cf-card { position: relative; display: block; margin: 0 0 8px; padding: 10px 11px; background: #fff; border: 1px solid #dfe5ea; border-radius: 5px; box-shadow: 0 1px 1px rgba(37, 53, 64, .05); }
.cf-board .list-group-item.cf-card:hover { border-color: #b7c3ce; }
.cf-board .list-group-item.cf-card:focus-within { outline: 2px solid #0078d7; outline-offset: 1px; }
.cf-card-top { display: flex; align-items: flex-start; gap: 6px; flex-wrap: wrap; }
.cf-card-name { font-size: 14px; font-weight: 700; color: #253540; overflow-wrap: anywhere; }
a.cf-card-name:hover, a.cf-card-name:focus { color: #0068be; text-decoration: none; }
a.cf-card-name::after { content: ""; position: absolute; inset: 0; }
a.cf-card-name:focus-visible { outline: none; }
.cf-card-sub { margin-top: 2px; color: #5f6d7a; font-size: 12px; overflow-wrap: anywhere; }
.cf-card-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 8px; }
.cf-card-foot { display: flex; align-items: center; margin-top: 9px; font-size: 12px; min-width: 0; }
.cf-card[hidden] { display: none !important; }
.cf-col-empty { margin: 0 8px 8px; padding: 14px 8px; text-align: center; color: #5f6d7a; font-size: 12px; border: 1px dashed #c9d2da; border-radius: 5px; }
.cf-col-empty[hidden] { display: none; }
.cf-board-empty { margin: 30px auto; max-width: 520px; text-align: center; color: #3d4b57; }
.cf-done { margin-top: 18px; max-width: 980px; }
.cf-done h2 { font-size: 16px; font-weight: 700; margin: 0 0 8px; }
.cf-done table { margin-bottom: 0; font-size: 13px; }
.cf-done th { color: #5f6d7a; font-weight: 600; font-size: 12px; }
.cf-done tr[hidden] { display: none; }

/* ---------- Admin pages ---------- */
.cf-admin { max-width: 1080px; padding-bottom: 30px; }
.cf-admin h1 { font-size: 22px; font-weight: 600; margin: 18px 0 6px; }
.cf-admin .cf-lead { color: #3d4b57; max-width: 70ch; margin-bottom: 16px; }
.cf-stage-cols, .cf-stage-row { display: grid; grid-template-columns: 28px minmax(170px, 1.1fr) 220px minmax(220px, 1.6fr) 160px; gap: 14px; align-items: start; }
.cf-stage-cols { padding: 0 14px 6px; color: #5f6d7a; font-size: 12px; font-weight: 600; }
.cf-stage-row { margin-bottom: 8px; padding: 12px 14px; background: #fff; border: 1px solid #dfe5ea; border-radius: 6px; }
.cf-stage-row.is-new { border-style: dashed; background: #fbfcfd; }
.cf-stage-row.is-deleting { background: #fdf6f7; border-color: #f4bfca; }
.cf-stage-row.is-deleting .cf-stage-main { opacity: .55; }
.cf-stage-num { padding-top: 6px; color: #5f6d7a; font-weight: 700; text-align: right; font-variant-numeric: tabular-nums; }
.cf-mode-help { margin-top: 5px; color: #5f6d7a; font-size: 12px; line-height: 1.35; }
.cf-people { display: flex; flex-wrap: wrap; gap: 6px; max-height: 136px; overflow: auto; padding: 1px; }
.cf-pick { display: inline-flex; align-items: center; gap: 6px; margin: 0; padding: 4px 10px 4px 8px; font-weight: 400; font-size: 13px; border: 1px solid #c9d2da; border-radius: 15px; cursor: pointer; background: #fff; }
.cf-pick input { margin: 0; }
.cf-pick:has(input:checked) { background: #e8f2fc; border-color: #8cbcea; color: #0b5cad; font-weight: 600; }
.cf-pick:focus-within { outline: 2px solid #0078d7; outline-offset: 1px; }
.cf-pool-note { padding-top: 6px; color: #5f6d7a; font-size: 12px; }
.cf-opts label { display: flex; align-items: center; gap: 6px; margin: 4px 0 6px; font-weight: 400; }
.cf-opts input { margin: 0; }
.cf-opts .cf-in-use { color: #5f6d7a; font-size: 12px; line-height: 1.35; }
.cf-delete-note { color: #9f1230; font-size: 12px; }
.cf-setting { margin: 0 0 18px; padding: 12px 14px; background: #fff; border: 1px solid #dfe5ea; border-radius: 6px; }
.cf-setting h2 { margin: 0 0 4px; font-size: 15px; font-weight: 700; }
.cf-setting p { margin: 0 0 8px; color: #5f6d7a; font-size: 12px; max-width: 70ch; }
.cf-setting-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; }
.cf-setting-row label { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-weight: 400; }
.cf-setting-row input[type=radio] { margin: 0; }
.cf-setting-row select.form-control { display: inline-block; width: auto; height: 30px; padding: 2px 6px; }
.cf-setting .cf-help { color: #5f6d7a; font-size: 12px; }
.cf-savebar { position: sticky; bottom: 0; z-index: 10; display: flex; align-items: center; gap: 12px; margin-top: 14px; padding: 12px 0; background: #fff; border-top: 1px solid #e3e8eb; }
.cf-savebar .cf-help { color: #5f6d7a; font-size: 12px; }
.cf-tpl-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px 16px; margin-bottom: 0; border-bottom: 1px solid #dfe5ea; }
.cf-tpl-tabs { display: flex; flex-wrap: wrap; gap: 2px; margin-bottom: -1px; }
.cf-tpl-tab { display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; color: #3d4b57; font-weight: 600; border: 1px solid transparent; border-bottom: 0; border-radius: 6px 6px 0 0; }
.cf-tpl-tab:hover, .cf-tpl-tab:focus { color: #0068be; text-decoration: none; background: #f4f6f8; }
.cf-tpl-tab.is-current { background: #fff; color: #253540; border-color: #dfe5ea; border-bottom: 1px solid #fff; }
.cf-tpl-default { height: 18px; font-size: 11px; padding: 0 6px; }
.cf-tpl-new { display: flex; flex-wrap: wrap; gap: 6px 8px; align-items: center; margin-top: 18px; padding-top: 14px; border-top: 1px solid #e3e8eb; }
.cf-tpl-new .form-control { width: 230px; height: 30px; }
.cf-admin .cf-defaults-form.cf-setting { border-top: 0; border-radius: 0 0 6px 6px; padding-top: 16px; }
.cf-tpl-head { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px 24px; margin-bottom: 14px; }
.cf-tpl-head .cf-field-label { display: block; margin: 0 0 4px; }
.cf-tpl-head .cf-tpl-name { width: 280px; height: 32px; }
.cf-tpl-isdefault { display: inline-flex; align-items: center; gap: 6px; margin: 0 0 7px; font-weight: 400; }
.cf-tpl-isdefault input { margin: 0; }
.cf-tpl-delete { margin-top: 4px; font-size: 13px; }
.cf-tpl-delete summary { color: #9f1230; cursor: pointer; display: inline-block; }
.cf-tpl-delete form { margin-top: 8px; padding: 10px 12px; background: #fdf6f7; border: 1px solid #f4bfca; border-radius: 5px; max-width: 560px; }
.cf-tpl-delete p { margin: 0 0 8px; color: #3d4b57; }
.cf-list-editor { list-style: none; margin: 0 0 10px; padding: 0; max-width: 560px; }
.cf-list-editor li { display: grid; grid-template-columns: 24px minmax(0, 1fr) auto; gap: 8px; align-items: center; margin-bottom: 6px; }
.cf-list-editor .cf-num { color: #5f6d7a; text-align: right; font-variant-numeric: tabular-nums; }
.cf-list-editor .form-control { height: 32px; }
.cf-row-tools { display: inline-flex; gap: 2px; }
.cf-row-tools .cf-icon-btn:hover { color: #253540; }
.cf-row-tools .cf-icon-btn.cf-del:hover { color: #9f1230; }

/* ---------- Customer page and sidebar ---------- */
.cf-side-files { list-style: none; margin: 6px 0 0; padding: 0; }
.cf-side-files li { padding: 5px 0; border-bottom: 1px solid #eef1f4; }
.cf-side-files li:last-child { border-bottom: 0; }
.cf-side-file-top { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.cf-side-file-label { font-weight: 600; color: #253540; overflow-wrap: anywhere; }
.cf-side-file-owner { margin-top: 3px; font-size: 12px; color: #3d4b57; }
.cf-hh-head { display: flex; align-items: center; gap: 6px; margin-top: 6px; }
.cf-hh-name { font-weight: 600; color: #253540; overflow-wrap: anywhere; }
.cf-hh-members { list-style: none; margin: 6px 0 8px; padding: 0; }
.cf-hh-members li { display: flex; align-items: center; gap: 6px; padding: 3px 0; }
.cf-hh-members li > .cf-hh-who { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.cf-inline-form { display: flex; gap: 6px; align-items: center; margin: 6px 0; }
.cf-inline-form .form-control { height: 30px; min-width: 0; }
.cf-confirm { margin: 6px 0; padding: 8px 10px; background: #fdf6f7; border: 1px solid #f4bfca; border-radius: 5px; font-size: 12px; color: #3d4b57; }
.cf-confirm .btn { margin-top: 6px; }
.cf-hh-results { list-style: none; margin: 4px 0 0; padding: 4px 0; border: 1px solid #c9d2da; border-radius: 4px; background: #fff; max-height: 260px; overflow: auto; }
.cf-hh-results li > a, .cf-hh-results li > span { display: block; padding: 5px 9px; color: #253540; white-space: normal; overflow-wrap: anywhere; font-size: 13px; }
.cf-hh-results li > a:hover, .cf-hh-results li > a:focus, .cf-hh-results li > a.is-active { background: #e8f2fc; text-decoration: none; outline: none; }
.cf-hh-results .cf-hh-res-sub { display: block; color: #5f6d7a; font-size: 12px; }
.cf-hh-error { color: #9f1230; font-size: 12px; margin-top: 4px; }
.cf-hh-error:empty { display: none; }
</style>
@endif
