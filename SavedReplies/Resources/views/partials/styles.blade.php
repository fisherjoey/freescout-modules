{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
<style{!! \Helper::cspNonceAttr() !!}>
/* Saved replies: manage list, form with preview, editor picker. */
.sr-page [hidden],.sr-picker [hidden],.sr-modal [hidden]{display:none!important}
.sr-page{max-width:1080px;padding-top:6px}
.sr-head{display:flex;align-items:center;justify-content:space-between;gap:16px;margin:18px 0 4px}
.sr-head h2{margin:0;font-size:24px}
.sr-intro{color:#5c6b79;margin:0 0 18px;max-width:760px}
.sr-toolbar{display:flex;align-items:center;gap:12px;margin-bottom:12px;flex-wrap:wrap}
.sr-search-wrap{position:relative;flex:0 1 340px}
.sr-search-wrap .glyphicon{position:absolute;left:10px;top:50%;margin-top:-7px;color:#5c6b79;font-size:13px;pointer-events:none}
.sr-search-wrap input{padding-left:30px}
.sr-scope .btn{font-size:13px}
.sr-scope .btn[aria-pressed=true]{background:#e8f0fb;border-color:#a8c4ec;color:#1f4f99;box-shadow:none}
.sr-count{color:#5c6b79;font-size:13px;margin-left:auto}
.sr-table{width:100%;border-collapse:separate;border-spacing:0;border:1px solid #dbe2e8;border-radius:6px;background:#fff}
.sr-table th{font-size:12px;font-weight:600;color:#5c6b79;background:#f6f8fa;border-bottom:1px solid #dbe2e8;padding:9px 14px;text-align:left}
.sr-table th:first-child{border-top-left-radius:6px}.sr-table th:last-child{border-top-right-radius:6px}
.sr-table td{padding:12px 14px;border-bottom:1px solid #edf1f4;vertical-align:top}
.sr-table tbody tr:last-child td{border-bottom:0}
.sr-table tbody tr:hover td{background:#fafcfd}
.sr-table .sr-name{font-weight:600;font-size:14px;color:#2a3b47}
.sr-table .sr-name a{color:#1f5f99}
.sr-table .sr-preview{color:#5c6b79;font-size:13px;margin-top:3px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;max-width:620px}
.sr-table td.sr-scope-cell{width:220px}
.sr-table td.sr-actions{width:1%;white-space:nowrap;text-align:right}
.sr-actions .btn{margin-left:4px}
.sr-actions .sr-danger{color:#a94442}
.sr-muted{color:#5c6b79}
.sr-readonly{font-size:12px;color:#5c6b79;border-bottom:1px dotted #8b98a5;cursor:help}
.sr-badge{display:inline-flex;align-items:center;gap:5px;padding:1px 8px;border-radius:10px;font-size:12px;font-weight:600;line-height:18px;border:1px solid}
.sr-badge .glyphicon{font-size:10px}
.sr-badge-personal{background:#eef1f4;border-color:#c3ccd5;color:#3f4c59}
.sr-badge-shared{background:#e7f5ea;border-color:#a9d6b4;color:#22622e}
.sr-mailbox{display:block;font-size:12px;color:#5c6b79;margin-top:3px}
.sr-empty{border:1px dashed #cdd6de;border-radius:6px;padding:40px 24px;text-align:center;color:#5c6b79;background:#fbfcfd}
.sr-empty h3{font-size:17px;color:#2a3b47;margin:0 0 6px}
.sr-empty p{max-width:520px;margin:0 auto 16px}
.sr-nomatch td{text-align:center;color:#5c6b79;padding:22px 14px}
/* Form */
.sr-form-page{max-width:1140px}
.sr-form-grid{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:28px;align-items:start}
.sr-form-page .help-block{color:#5c6b79}
.sr-scope-hint{display:flex;gap:8px;align-items:flex-start;margin-top:6px;font-size:13px;color:#4a5866}
.sr-scope-hint .glyphicon{color:#5c6b79;margin-top:2px}
.sr-text-label{display:flex;align-items:center;justify-content:space-between;margin-bottom:5px}
.sr-text-label label{margin:0}
.sr-vars-menu{max-height:360px;overflow-y:auto;min-width:250px}
.sr-vars-menu .dropdown-header{font-size:12px;color:#5c6b79;padding-top:8px}
.sr-vars-menu code{font-size:11px;color:#5c6b79;background:none;padding:0;margin-left:6px}
.sr-preview-panel{position:sticky;top:16px;border:1px solid #dbe2e8;border-radius:6px;background:#fff}
.sr-preview-panel h3{font-size:14px;font-weight:600;margin:0;padding:10px 14px;border-bottom:1px solid #dbe2e8;background:#f6f8fa;border-radius:6px 6px 0 0}
.sr-preview-note{font-size:12px;color:#5c6b79;padding:8px 14px 0;margin:0}
.sr-preview-body{padding:10px 14px 14px;font-size:14px;color:#1f2b36;max-height:520px;overflow:auto;word-wrap:break-word}
.sr-preview-body p{margin:0 0 10px}
.sr-preview-body ul,.sr-preview-body ol{padding-left:22px;margin:0 0 10px}
.sr-preview-empty{color:#5c6b79;font-style:italic}
.sr-preview-body mark.sr-unknown{background:#fdf0e3;color:#8a4710;border:1px solid #efc196;border-radius:3px;padding:0 3px}
.sr-preview-body .sr-image{color:#5c6b79}
.sr-form-actions{display:flex;gap:8px;align-items:center;margin-top:18px}
@media (max-width:1100px){.sr-form-grid{grid-template-columns:1fr}.sr-preview-panel{position:static}}
/* Picker in the conversation editor */
.sr-picker .modal-dialog{width:820px;max-width:calc(100% - 20px)}
.sr-picker .modal-body{padding:0}
.sr-picker-grid{display:grid;grid-template-columns:310px minmax(0,1fr);height:400px}
.sr-picker-left{border-right:1px solid #e3e8ed;display:flex;flex-direction:column;min-height:0}
.sr-picker-search{padding:12px;border-bottom:1px solid #edf1f4;position:relative}
.sr-picker-search .glyphicon{position:absolute;left:23px;top:50%;margin-top:-7px;color:#5c6b79;font-size:13px;pointer-events:none}
.sr-picker-search input{padding-left:30px}
.sr-list{overflow-y:auto;flex:1;padding:4px 0 8px;margin:0;list-style:none}
.sr-group{padding:10px 14px 4px;font-size:12px;font-weight:600;color:#5c6b79}
.sr-item{padding:7px 14px;cursor:pointer;border-left:3px solid transparent}
.sr-item .sr-item-name{display:block;font-weight:600;color:#2a3b47;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sr-item .sr-item-preview{display:block;font-size:12px;color:#5c6b79;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sr-item:hover{background:#f6f8fa}
.sr-item[aria-selected=true]{background:#e8f1fb;border-left-color:#3a7bd5}
.sr-list-note{padding:18px 14px;color:#5c6b79;font-size:13px}
.sr-list-note a{display:inline-block;margin-top:6px}
.sr-picker-right{display:flex;flex-direction:column;min-height:0}
.sr-picker-right h5{margin:0;padding:14px 18px 4px;font-size:15px;font-weight:600;color:#2a3b47}
.sr-picker-scope{padding:0 18px 8px;font-size:12px;color:#5c6b79;border-bottom:1px solid #edf1f4}
.sr-picker-preview{padding:12px 18px;overflow-y:auto;flex:1;font-size:14px;color:#1f2b36;word-wrap:break-word}
.sr-picker-preview p{margin:0 0 10px}
.sr-picker-preview ul,.sr-picker-preview ol{padding-left:22px}
.sr-picker-state{padding:40px 24px;text-align:center;color:#5c6b79}
.sr-picker-state.text-danger{color:#a94442}
.sr-picker .modal-footer{display:flex;align-items:center;gap:8px}
.sr-picker .modal-footer .sr-manage{margin-right:auto;font-size:13px}
.sr-picker kbd{background:#eef1f4;color:#3f4c59;box-shadow:none;border:1px solid #c3ccd5;font-size:11px;padding:0 4px}
.sr-picker-keys{font-size:12px;color:#5c6b79}
@media (max-width:900px){.sr-picker-grid{grid-template-columns:1fr;height:auto}.sr-picker-right{display:none}}
</style>
