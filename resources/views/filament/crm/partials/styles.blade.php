@once
<style>
    .crm-muted { color: var(--gray-500); font-size: .8125rem; }
    .crm-grid { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); }
    .crm-card { border: 1px solid var(--gray-200); border-radius: .75rem; background: #fff; padding: .625rem; font-size: .8125rem; }
    .dark .crm-card { border-color: rgba(255,255,255,.1); background: rgba(255,255,255,.04); }
    .crm-thumb { display: block; width: 100%; aspect-ratio: 4/3; object-fit: cover; border-radius: .5rem; background: var(--gray-100); }
    .crm-file-icon { display: flex; align-items: center; justify-content: center; width: 100%; aspect-ratio: 4/3; border-radius: .5rem; background: var(--gray-100); color: var(--gray-500); font-weight: 700; letter-spacing: .05em; }
    .dark .crm-thumb, .dark .crm-file-icon { background: rgba(255,255,255,.06); }
    .crm-name { display: block; margin-top: .375rem; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .crm-row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
    .crm-between { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
    .crm-link { color: var(--primary-600); font-weight: 600; text-decoration: none; }
    .crm-link:hover { text-decoration: underline; }
    .crm-danger { color: var(--danger-600); font-weight: 600; background: none; border: 0; cursor: pointer; padding: 0; }
    .crm-input, .crm-select { border: 1px solid var(--gray-300); border-radius: .5rem; padding: .4rem .6rem; font-size: .875rem; background: #fff; color: inherit; max-width: 100%; }
    .dark .crm-input, .dark .crm-select { background: rgba(255,255,255,.05); border-color: rgba(255,255,255,.15); }
    .crm-filebtn { position: relative; display: inline-flex; align-items: center; gap: .375rem; border: 1px solid var(--gray-300); border-radius: .5rem; padding: .45rem .8rem; font-size: .875rem; font-weight: 600; cursor: pointer; background: #fff; overflow: hidden; }
    .dark .crm-filebtn { background: rgba(255,255,255,.05); border-color: rgba(255,255,255,.15); }
    .crm-filebtn input[type=file] { position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%; }
    .crm-checklist { list-style: none; margin: 0; padding: 0; display: grid; gap: .375rem; }
    .crm-checklist li { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; border: 1px solid var(--gray-200); border-radius: .5rem; padding: .5rem .75rem; font-size: .875rem; }
    .dark .crm-checklist li { border-color: rgba(255,255,255,.1); }
    .crm-ok { color: var(--success-600); font-weight: 700; }
    .crm-miss { color: var(--danger-600); font-weight: 700; }
    .crm-error { color: var(--danger-600); font-size: .8125rem; }
    .crm-timeline { list-style: none; margin: 0; padding: 0; border-left: 2px solid var(--gray-200); }
    .dark .crm-timeline { border-color: rgba(255,255,255,.12); }
    .crm-timeline > li { position: relative; padding: 0 0 1rem 1rem; font-size: .875rem; }
    .crm-timeline > li::before { content: ''; position: absolute; left: -6px; top: .35rem; width: 10px; height: 10px; border-radius: 50%; background: var(--primary-500); }
    .crm-timeline .crm-changes { margin: .25rem 0 0; padding: 0; list-style: none; color: var(--gray-600); font-size: .8125rem; }
    .dark .crm-timeline .crm-changes { color: var(--gray-400); }
    .crm-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .crm-table th, .crm-table td { text-align: left; padding: .5rem .625rem; border-bottom: 1px solid var(--gray-200); vertical-align: top; }
    .dark .crm-table th, .dark .crm-table td { border-color: rgba(255,255,255,.1); }
    .crm-table th { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--gray-500); }
    .crm-num { text-align: right !important; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .crm-scroll { overflow-x: auto; }
</style>
@endonce
