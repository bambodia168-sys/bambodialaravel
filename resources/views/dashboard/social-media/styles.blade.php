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
.smm-toolbar{display:flex;align-items:center;flex-wrap:wrap;gap:4px;background:var(--surface-2);border:1px solid var(--line);border-radius:10px;padding:6px}
.smm-toolbar button{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-width:34px;min-height:34px;padding:5px 8px;border:1px solid transparent;border-radius:6px;background:transparent;color:var(--text);font:inherit;cursor:pointer}
.smm-toolbar button:hover:not(:disabled){background:var(--surface);border-color:var(--line)}.smm-toolbar button:disabled{opacity:.4;cursor:default}
.smm-toolbar button:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.smm-form textarea:focus-visible,.smm-filter input:focus-visible,.smm-filter select:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.smm-filter,.smm-editor-tools{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:12px}
.smm-filter input,.smm-filter select{background:var(--surface);color:var(--text);border:1px solid var(--line);border-radius:9px;padding:10px;min-width:0;font:inherit;max-width:100%}
.smm-filter input{flex:1;min-width:min(180px,100%)}
.smm-picker{border:1px solid var(--line);border-radius:10px;padding:12px;background:var(--surface)}
.smm-picker[hidden],.smm-editor-tools[hidden]{display:none}
.smm-picker-row{display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid var(--line);padding:10px 0;overflow-wrap:anywhere}
.smm-listing-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:14px;margin:14px 0}
.smm-listing-card{border:1px solid var(--line);border-radius:12px;overflow:hidden;min-width:0;background:var(--surface)}
.smm-listing-card>img,.smm-listing-placeholder{width:100%;aspect-ratio:16/9;object-fit:cover;background:var(--surface-2);display:grid;place-items:center}
.smm-listing-info{padding:12px;overflow-wrap:anywhere}.smm-listing-info h2{margin:6px 0}.smm-listing-info p{color:var(--muted);display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.smm-listing-selected{display:grid;gap:4px;border:1px solid var(--line);border-radius:10px;padding:12px;background:var(--surface-2)}
.smm-grid{align-items:start}
.smm-composer{grid-template-columns:minmax(0,2.25fr) minmax(240px,1fr);align-items:start;gap:20px}
.smm-editor-column{display:grid;gap:12px;min-width:0}
.smm-composer textarea{min-height:250px}
.smm-destinations{min-width:0}.smm-destinations fieldset{background:var(--surface-2)}
.smm-page-list{display:grid;gap:8px;max-height:340px;overflow:auto;padding:3px}
.smm-page-row[hidden],[data-smm-no-destinations][hidden]{display:none}
.smm-connection-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-bottom:20px}
.smm-connection-card,.smm-library-item{border:1px solid var(--line);border-radius:12px;padding:14px;background:var(--surface);min-width:0;display:grid;gap:8px;align-content:start}
.smm-connection-card h3{margin:0;font-size:1rem}.smm-connection-card p{margin:0}
.smm-connection-card button:disabled{opacity:.55;cursor:not-allowed}
.smm-library-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,150px),1fr));gap:12px;margin:12px 0}
.smm-library-item{padding:8px;overflow-wrap:anywhere}.smm-library-item img,.smm-library-item video{width:100%;aspect-ratio:16/9;object-fit:contain;background:var(--surface-2);border-radius:7px}
@media(max-width:900px){.smm-composer{grid-template-columns:1fr}}
@media(max-width:600px){.smm-connection-grid{grid-template-columns:1fr}}
.smm-account-menu{display:block;min-width:36px}
.smm-account-menu>summary{list-style:none;display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;padding:0;cursor:pointer}
.smm-account-menu>summary::-webkit-details-marker{display:none}
.smm-account-menu-content{display:grid;gap:12px;width:min(240px,65vw);margin-top:8px;padding:12px;border:1px solid var(--line);border-radius:10px;background:var(--surface)}
.smm-account-menu-content form+form{border-top:1px solid var(--line);padding-top:12px}
.smm-account-menu-content input,.smm-account-menu-content button{width:100%}
.smm-account-menu>summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
</style>
