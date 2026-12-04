<style>
.smm-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px;margin-bottom:16px}
.smm-metric{display:flex;flex-direction:column;gap:6px;padding:16px;color:inherit;text-decoration:none}
.smm-metric strong{font-size:1.7rem;line-height:1.2}
.smm-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:16px;margin-bottom:16px}
.smm-panel{padding:20px;min-width:0;margin-bottom:14px}
.smm-form{display:grid;gap:12px}.smm-form textarea{width:100%;min-height:150px;resize:vertical}
.smm-pages{display:grid;gap:8px}.smm-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.smm-body{white-space:pre-wrap;overflow-wrap:anywhere}
@media(max-width:760px){.smm-grid{grid-template-columns:1fr}.smm-panel{padding:14px}}
.smm-metric{border:1px solid var(--line);border-radius:12px;background:var(--surface)}
.smm-metric:hover{background:var(--surface-2);text-decoration:none}
.smm-metric:focus-visible,.smm-actions a:focus-visible,.smm-actions button:focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.smm-panel h2{font-size:1.05rem;margin:0 0 12px;color:var(--text)}
.smm-form fieldset{min-width:0;border:1px solid var(--line);border-radius:10px;padding:12px;margin:0}
.smm-form legend{padding:0 6px;font-weight:650}
.smm-page-row{display:flex;align-items:center;gap:8px;min-width:0;overflow-wrap:anywhere}
.smm-page-row input{width:auto;flex:none}
.smm-form textarea,.smm-form input:not([type=checkbox]):not([type=radio]):not([type=hidden]),.smm-form select{box-sizing:border-box;max-width:100%;min-width:0;background:var(--surface);color:var(--text);border:1px solid var(--line);border-radius:10px;padding:10px;font:inherit}
.smm-divider{border:0;border-top:1px solid var(--line);margin:16px 0}
.smm-attachment-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,150px));gap:10px;margin:10px 0}
.smm-attachment-grid figure{margin:0;min-width:0}
.smm-attachment-grid img,.smm-attachment-grid video{width:100%;height:100px;object-fit:contain;background:var(--surface-2);border:1px solid var(--line);border-radius:8px}
.smm-provider{display:flex;align-items:center;gap:8px}
@media(max-width:480px){.smm-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.smm-actions form{max-width:100%}}
</style>
@if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
