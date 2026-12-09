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
.smm-toolbar{display:flex;align-items:center;flex-wrap:wrap;gap:4px 8px;background:transparent;border:0;border-bottom:1px solid var(--line);padding:2px 0 8px}
.smm-toolbar-group{display:flex;align-items:center;flex-wrap:wrap;gap:2px;min-width:0;max-width:100%;padding-inline-end:7px;border-inline-end:1px solid var(--line)}
.smm-toolbar-group:last-child{border:0;padding-inline-end:0}
.smm-toolbar button{display:inline-flex;align-items:center;justify-content:center;flex:none;min-width:36px;min-height:36px;padding:7px;border:0;border-radius:4px;background:transparent;box-shadow:none;color:var(--text);font:inherit;cursor:pointer}
.smm-toolbar button svg{display:block;width:20px;height:20px;flex:none;pointer-events:none}
.smm-toolbar button:hover:not(:disabled),.smm-toolbar button[aria-expanded=true]{background:transparent;border:0;box-shadow:none;color:var(--accent)}
.smm-toolbar button:disabled{opacity:.4;cursor:default}
.smm-toolbar button:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
@media(pointer:coarse){.smm-toolbar button{min-width:44px;min-height:44px}}
.smm-form textarea:focus-visible,.smm-filter input:focus-visible,.smm-filter select:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.smm-filter,.smm-editor-tools{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:12px}
.smm-filter input,.smm-filter select{background:var(--surface);color:var(--text);border:1px solid var(--line);border-radius:9px;padding:10px;min-width:0;font:inherit;max-width:100%}
.smm-filter input{flex:1;min-width:min(180px,100%)}
.smm-picker{border:1px solid var(--line);border-radius:10px;padding:12px;background:var(--surface)}
.smm-picker[hidden],.smm-editor-tools[hidden]{display:none}
.smm-picker-thumb{width:88px;aspect-ratio:16/10;object-fit:contain;border:1px solid var(--line);border-radius:8px;background:var(--surface-2);flex:none}
.smm-picker-row>div{flex:1;min-width:0}
.smm-pending-media{display:grid;gap:8px;margin-top:10px}
.smm-pending-media img,.smm-pending-live-image{display:block;width:100%;aspect-ratio:16/9;object-fit:contain;border:1px solid var(--line);border-radius:8px;background:var(--surface)}
.smm-pending-media[hidden],.smm-pending-media [hidden],.smm-pending-live-image[hidden],[data-smm-no-media][hidden]{display:none}
@media(max-width:600px){.smm-picker-thumb{width:60px}.smm-picker-row{flex-wrap:wrap}}
.smm-picker-row{display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid var(--line);padding:10px 0;overflow-wrap:anywhere}
.smm-listing-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:14px;margin:14px 0}
.smm-listing-card{border:1px solid var(--line);border-radius:12px;overflow:hidden;min-width:0;background:var(--surface)}
.smm-listing-card>img,.smm-listing-card>video,.smm-listing-placeholder{width:100%;aspect-ratio:16/9;object-fit:cover;background:var(--surface-2);display:grid;place-items:center}
.smm-listings-intro{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
.smm-listings-intro>a{margin-left:auto;flex:none}
.smm-listing-placeholder{position:relative;align-content:center;gap:6px}
.smm-listing-placeholder small{padding:4px 8px;border-radius:6px;background:var(--surface);color:var(--muted)}
.smm-telegram-media{max-width:640px;margin:16px 0;border:1px solid var(--line);border-radius:12px;overflow:hidden}
.smm-telegram-media>img,.smm-telegram-media>video{display:block;width:100%;aspect-ratio:16/9;object-fit:contain;background:var(--surface-2)}
.smm-telegram-message{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.65}
@media(max-width:600px){.smm-listings-intro>a{margin-left:0}}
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
.smm-account-trigger,.smm-account-close{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;padding:0;border:1px solid transparent;border-radius:9px;background:transparent;color:var(--muted);cursor:pointer;flex:none}
.smm-account-trigger:hover,.smm-account-trigger:focus-visible,.smm-account-close:hover{background:var(--surface-2);border-color:var(--line);color:var(--text)}
.smm-account-trigger:focus-visible,.smm-account-close:focus-visible,.smm-account-option:focus-visible,.smm-account-dialog input:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.smm-account-popover{position:fixed;inset:auto;margin:0;padding:5px;width:204px;max-width:calc(100vw - 20px);box-sizing:border-box;border:1px solid var(--line);border-radius:12px;background:var(--surface);color:var(--text);box-shadow:0 12px 36px rgba(0,0,0,.18);overflow:auto;max-height:calc(100dvh - 20px)}
.smm-account-popover:not(:popover-open){display:none}
.smm-account-popover:popover-open{display:grid;gap:2px}
.smm-account-popover-label{font-size:.72rem;letter-spacing:.03em;font-weight:650;color:var(--muted);padding:7px 9px 5px}
.smm-account-option{display:flex;align-items:center;gap:10px;width:100%;min-height:40px;padding:9px 10px;border:0;border-radius:7px;background:transparent;color:var(--text);font:inherit;font-size:.9rem;font-weight:550;text-align:left;cursor:pointer}
.smm-account-option:hover{background:var(--surface-2)}
.smm-account-danger{color:#b42318}
[data-theme=dark] .smm-account-danger{color:#fda4af}
.smm-account-dialog{position:fixed;inset:0;margin:auto;width:min(440px,calc(100vw - 24px));max-width:calc(100vw - 24px);max-height:calc(100dvh - 24px);box-sizing:border-box;overflow:auto;padding:22px;border:1px solid var(--line);border-radius:16px;background:var(--surface);color:var(--text);box-shadow:0 24px 72px rgba(0,0,0,.24);text-align:left}
.smm-account-dialog:not([open]){display:none}
.smm-account-dialog::backdrop{background:rgba(15,23,42,.56)}
.smm-account-dialog-header{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:12px}
.smm-account-dialog-symbol{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;border-radius:12px;background:var(--surface-2);border:1px solid var(--line)}
.smm-account-dialog h3{font-size:1.18rem;line-height:1.35;margin:0 0 6px;color:var(--text)}
.smm-account-description{font-size:.88rem;color:var(--muted);margin:0 0 16px;line-height:1.5}
.smm-account-identity{display:flex;gap:10px;align-items:center;padding:12px;margin:0 0 18px;border:1px solid var(--line);border-radius:10px;background:var(--surface-2);overflow-wrap:anywhere}
.smm-account-identity div{min-width:0;display:grid;gap:3px}
.smm-account-identity small{color:var(--muted);font-size:.78rem}
.smm-account-dialog .smm-form{gap:9px}
.smm-account-dialog .smm-form label{font-size:.87rem;font-weight:600}
.smm-account-dialog .smm-form input:not([type=hidden]){width:100%}
.smm-account-dialog-actions{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-top:12px}
.smm-account-dialog-actions .btn{min-height:42px;flex:1}
.smm-account-destructive{background:#b42318!important;border-color:#b42318!important;color:#fff!important}
.smm-account-destructive:hover{background:#912018!important;border-color:#912018!important}
@media(max-width:480px){.smm-account-dialog{padding:16px}.smm-account-dialog-actions .btn{min-width:0}}
.smm-editor-heading{display:flex;align-items:center;justify-content:space-between;gap:8px}
.smm-editor-heading>label,.smm-editor-heading>strong{font-weight:650}
.smm-editor-heading>span,.smm-editor-heading>small{font-size:.78rem}
.smm-picker-help{margin:6px 0 12px;font-size:.85rem}
.smm-picker-close{min-width:32px;min-height:32px;padding:4px}
.smm-live-preview{margin-top:14px;border:1px solid var(--line);border-radius:12px;padding:14px;background:var(--surface);min-width:0}
.smm-live-preview h2{margin:0;font-size:.95rem}
.smm-preview-identity{display:flex;gap:10px;align-items:center;margin:14px 0 10px}
.smm-preview-avatar{width:38px;height:38px;display:grid;place-items:center;border-radius:50%;background:var(--surface-2);border:1px solid var(--line);flex:none}
.smm-preview-identity>div{display:grid;gap:2px;min-width:0}
.smm-preview-identity strong{font-size:.88rem}
.smm-preview-identity small,.smm-live-preview>small{font-size:.76rem}
.smm-live-preview .smm-body{font-size:.9rem;line-height:1.6;max-height:360px;overflow:auto;overflow-wrap:anywhere;margin:10px 0}
.smm-live-preview [hidden]{display:none}
.smm-composer-layout{display:grid;grid-template-columns:minmax(0,1.8fr) minmax(280px,1fr);gap:20px;align-items:start}
.smm-composer-sidebar{display:grid;gap:14px;min-width:0;align-content:start}
.smm-sidebar-card{min-width:0;margin:0;padding:14px;border:1px solid var(--line);border-radius:12px;background:var(--surface-2)}
.smm-sidebar-card h2{font-size:1rem;margin:0}
.smm-sidebar-hint{font-size:.82rem;line-height:1.5;margin:8px 0}
.smm-media-source{display:grid;grid-template-columns:1fr;gap:8px;margin-top:12px}
.smm-media-source .btn{width:100%;justify-content:center;font-size:.85rem}
.smm-upload-panel{margin-top:10px;min-width:0}
.smm-upload-panel[hidden]{display:none}
.smm-sidebar-attachments{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-top:10px}
.smm-sidebar-attachments figure{position:relative;margin:0;min-width:0}
.smm-sidebar-attachments figure:only-child{grid-column:1/-1}
.smm-sidebar-attachments img,.smm-sidebar-attachments video{display:block;box-sizing:border-box;width:100%;height:auto;aspect-ratio:16/9;object-fit:cover;border:0;border-radius:8px}
.smm-sidebar-attachments figure:only-child img,.smm-sidebar-attachments figure:only-child video{aspect-ratio:auto;object-fit:contain;max-height:65dvh;background:var(--surface)}
.smm-sidebar-attachments figure:only-child img{max-height:none}
.smm-live-media{display:grid;gap:8px;min-width:0;margin:10px 0 12px}
.smm-live-media-heading{display:flex;align-items:center;gap:6px;font-size:.78rem;color:var(--text)}
.smm-live-media-heading svg{flex:none}
.smm-live-media-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;min-width:0}
.smm-live-media-grid :only-child{grid-column:1/-1}
.smm-live-media-grid img,.smm-live-media-grid video,.smm-live-media .smm-pending-live-image{display:block;box-sizing:border-box;width:100%;height:auto;aspect-ratio:auto;object-fit:contain;border:0;border-radius:8px;background:var(--surface)}
.smm-live-media small{font-size:.76rem;overflow-wrap:anywhere}
.smm-live-media [hidden]{display:none!important}
.smm-remove-attachment{position:absolute;top:4px;right:4px;display:grid;place-items:center;width:28px;height:28px;border-radius:50%;background:var(--surface);color:var(--text);border:1px solid var(--line);cursor:pointer}
.smm-composer-sidebar .smm-page-row{display:grid;grid-template-columns:auto auto minmax(0,1fr);gap:8px;align-items:center;padding:6px 2px}
.smm-composer-sidebar .smm-page-row[hidden]{display:none}
.smm-destination-label{display:grid;gap:2px;min-width:0;overflow-wrap:break-word}
.smm-destination-label strong{font-size:.9rem;font-weight:550}
.smm-destination-label small{font-size:.75rem;line-height:1.4}
.smm-composer-sidebar .smm-live-preview{margin:0}
.smm-composer-actionbar{display:flex;flex-wrap:wrap;justify-content:flex-end;align-items:center;gap:8px;margin-top:6px;padding-top:14px;border-top:1px solid var(--line)}
.smm-secondary-actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;padding-top:14px;margin-top:16px;border-top:1px solid var(--line)}
.smm-library-item strong{font-size:.85rem;font-weight:550;overflow-wrap:anywhere}
.smm-library-item .btn{width:100%}
@media(max-width:900px){.smm-composer-layout{grid-template-columns:1fr}}
@media(max-width:480px){.smm-composer-actionbar .btn,.smm-secondary-actions form{flex:1}.smm-secondary-actions .btn{width:100%}}
.smm-review-media{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:16px;align-items:start}
.smm-review-media-single{grid-template-columns:minmax(0,1fr)}
.smm-review-photo{display:block;position:relative;min-width:0;overflow:hidden;border:1px solid var(--line);border-radius:12px;background:var(--surface-2);text-decoration:none}
.smm-review-photo img,.smm-review-media>video{display:block;width:100%;height:auto;max-height:75dvh;object-fit:contain;border-radius:12px}
.smm-review-expand{display:flex;align-items:center;gap:6px;position:absolute;bottom:10px;right:10px;border:1px solid rgba(255,255,255,.32);border-radius:8px;background:rgba(15,23,42,.85);color:#fff;padding:8px 12px;font-size:.8rem;font-weight:600}
.smm-review-photo:focus-visible,.smm-photo-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.smm-photo-dialog{position:fixed;inset:0;box-sizing:border-box;width:100vw;max-width:none;height:100dvh;max-height:none;margin:0;padding:0;border:0;background:#10141c;color:#fff;overflow:hidden}
.smm-photo-dialog:not([open]){display:none}.smm-photo-dialog[open]{display:grid;grid-template-rows:auto minmax(0,1fr)}
.smm-photo-dialog::backdrop{background:#10141c}
.smm-photo-dialog-header{display:flex;align-items:center;justify-content:space-between;padding:12px 20px;gap:12px;border-bottom:1px solid rgba(255,255,255,.15)}
.smm-photo-dialog-header h2{color:#fff;font-size:1rem;margin:0}
.smm-photo-close{display:flex;align-items:center;gap:8px;color:#fff;background:transparent;border:1px solid rgba(255,255,255,.4);border-radius:8px;padding:8px 12px;cursor:pointer;font:inherit}
.smm-photo-dialog-content{min-height:0;min-width:0;display:grid;place-items:center;padding:12px;overflow:hidden}
.smm-photo-dialog-content img{display:block;width:100%;height:100%;min-height:0;object-fit:contain}
@media(max-width:600px){.smm-review-media{grid-template-columns:minmax(0,1fr)}.smm-photo-dialog-header{padding:10px 12px}.smm-photo-dialog-content{padding:6px}}
</style>
