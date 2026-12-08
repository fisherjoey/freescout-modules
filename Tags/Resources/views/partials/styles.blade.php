{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<style{!! \Helper::cspNonceAttr() !!}>
/* Tags: chips, the add-tag combobox and the manage page. */
.tg-bar [hidden],.tg-manage-page [hidden],.tg-modal [hidden],.tg-listbox[hidden]{display:none!important}
.fs-tag.tg-chip{display:inline-flex;align-items:center;max-width:240px;border:1px solid;border-radius:4px;padding:0 7px;font-size:12px;font-weight:600;line-height:18px;margin:0 5px 0 0;vertical-align:middle;letter-spacing:.1px}
.fs-tag.tg-chip a,.fs-tag.tg-chip .fs-tag-name,.fs-tag.tg-chip a:hover,.fs-tag.tg-chip a:focus{color:inherit!important;text-decoration:none}
.tg-chip .fs-tag-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0}
.conv-subject .fs-tag.tg-row-tag{top:0;border-radius:4px;padding:0 6px;line-height:17px;margin-right:6px}
.tg-bar{display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding:0 20px 12px;margin:-4px 0 0;font-size:13px;min-height:30px}
.tg-chips{display:contents}
.tg-bar .fs-tag.tg-chip{font-size:13px;line-height:20px;padding:1px 2px 1px 9px;margin:0}
.tg-bar .tg-chip a.fs-tag-name:hover{text-decoration:underline}
.tg-remove{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;margin-left:3px;padding:0;border:0;border-radius:3px;background:transparent;color:inherit;font-size:16px;line-height:1;opacity:.75;cursor:pointer}
.tg-remove:hover{opacity:1;background:rgba(20,40,60,.1)}
.tg-remove:focus-visible,.tg-bar a.fs-tag-name:focus-visible,.tg-swatch:focus-visible,.tg-color-btn:focus-visible{outline:2px solid #1f6fd1;outline-offset:1px;opacity:1}
.tg-remove[disabled]{cursor:wait;opacity:.4}
.tg-combo{position:relative;display:inline-block}
.tg-combo>.glyphicon-plus{position:absolute;left:8px;top:50%;margin-top:-6px;font-size:10px;color:#5c6b79;pointer-events:none}
input.tg-input{width:180px;height:24px;padding:2px 8px 2px 23px;border:1px dashed #a9b6c2;border-radius:4px;background:#fff;font-size:13px;color:#2a3b47;box-shadow:none}
input.tg-input::placeholder{color:#5c6b79;opacity:1}
input.tg-input:hover{border-color:#7f8f9e}
input.tg-input:focus{border:1px solid #3a7bd5;outline:0;box-shadow:0 0 0 3px rgba(58,123,213,.2)}
input.tg-input[aria-busy=true]{background:#f6f8fa}
.tg-listbox{position:absolute;top:100%;left:0;z-index:1040;min-width:100%;width:260px;max-height:272px;overflow-y:auto;margin:4px 0 0;padding:4px 0;list-style:none;background:#fff;border:1px solid #cfd8e0;border-radius:4px;box-shadow:0 8px 20px rgba(28,52,77,.14);text-align:left}
.tg-listbox[hidden]{display:none}
.tg-option{display:flex;align-items:center;gap:8px;padding:5px 10px;font-size:13px;color:#2a3b47;cursor:pointer;line-height:20px}
.tg-option .fs-tag.tg-chip{margin:0}
.tg-option[aria-selected=true]{background:#e8f1fb}
.tg-option-create{color:#1f4f99}
.tg-option-create .glyphicon{font-size:10px}
.tg-option-note{padding:6px 10px;font-size:12px;color:#5c6b79;cursor:default}
.tg-status{font-size:12px;color:#5c6b79}
.tg-error{font-size:12px;color:#a94442}
.tg-error:empty,.tg-status:empty{display:none}
.tg-limit{font-size:12px;color:#5c6b79}
.tg-search-combo{display:block}
.tg-search-combo input.form-control{width:100%}
/* Manage > Tags */
.tg-manage-page{max-width:1080px;padding-top:6px}
.tg-manage-head{display:flex;align-items:baseline;justify-content:space-between;gap:16px;margin:18px 0 4px}
.tg-manage-head h2{margin:0;font-size:24px}
.tg-manage-intro{color:#5c6b79;max-width:760px;margin:0 0 18px}
.tg-table{width:100%;border-collapse:separate;border-spacing:0;border:1px solid #dbe2e8;border-radius:6px;background:#fff}
.tg-table th{font-size:12px;font-weight:600;color:#5c6b79;background:#f6f8fa;border-bottom:1px solid #dbe2e8;padding:9px 14px;text-align:left;white-space:nowrap}
.tg-table th:first-child{border-top-left-radius:6px}.tg-table th:last-child{border-top-right-radius:6px}
.tg-table td{padding:10px 14px;border-bottom:1px solid #edf1f4;vertical-align:middle}
.tg-table tr:last-child td{border-bottom:0}
.tg-table tbody tr:hover td{background:#fafcfd}
.tg-table td:nth-child(2),.tg-table th:nth-child(2){text-align:right;width:130px;font-variant-numeric:tabular-nums}
.tg-table td.tg-actions{text-align:right;white-space:nowrap;width:1%}
.tg-table .tg-zero{color:#5c6b79}
.tg-name-cell{min-width:220px}
.tg-name-cell .fs-tag.tg-chip{font-size:13px;line-height:20px;padding:1px 9px}
.tg-rename-form{display:flex;gap:6px;align-items:center;margin:0}
.tg-rename-form input{max-width:240px;height:30px}
.tg-color-btn{display:inline-flex;align-items:center;gap:7px;padding:3px 8px 3px 6px;border:1px solid #d3dbe2;border-radius:4px;background:#fff;color:#2a3b47;font-size:13px;line-height:20px}
.tg-color-btn:hover{border-color:#9fb0bf}
.tg-dot{display:inline-block;width:14px;height:14px;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(0,0,0,.12);flex:none}
.tg-palette{padding:10px;min-width:0;width:auto}
.tg-palette form{display:grid;grid-template-columns:repeat(3,auto);gap:6px;margin:0}
.tg-swatch{display:flex;align-items:center;gap:7px;padding:4px 10px 4px 6px;border:1px solid transparent;border-radius:4px;background:#fff;font-size:13px;color:#2a3b47;white-space:nowrap;text-align:left}
.tg-swatch:hover{background:#f3f6f9;border-color:#dbe2e8}
.tg-swatch[aria-pressed=true]{border-color:#3a7bd5;background:#eef4fc}
.tg-swatch .glyphicon-ok{font-size:10px;color:#1f4f99;margin-left:auto}
.tg-actions .btn{margin-left:4px}
.tg-actions .btn-link.tg-danger{color:#a94442}
.tg-empty{border:1px dashed #cdd6de;border-radius:6px;padding:36px 24px;text-align:center;color:#5c6b79;background:#fbfcfd}
.tg-empty h3{font-size:17px;color:#2a3b47;margin:0 0 6px}
.tg-modal .modal-body p{margin-bottom:10px}
.tg-modal .tg-merge-preview{display:flex;align-items:center;gap:10px;padding:10px 12px;background:#f6f8fa;border-radius:4px;margin:4px 0 12px}
.tg-modal .tg-merge-preview .glyphicon{color:#5c6b79;font-size:11px}
@media (max-width:1100px){.tg-table td,.tg-table th{padding:9px 10px}.tg-actions .btn{margin-left:2px}}
</style>
