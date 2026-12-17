@once
<style>
    .gr-muted { color: var(--gray-500); font-size: .8125rem; }
    .gr-scroll { overflow-x: auto; }
    .gr-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .gr-table th, .gr-table td { text-align: left; padding: .45rem .6rem; border-bottom: 1px solid var(--gray-200); vertical-align: top; }
    .dark .gr-table th, .dark .gr-table td { border-color: rgba(255,255,255,.1); }
    .gr-table th { font-weight: 600; font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--gray-500); }
    .gr-num { text-align: right !important; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .gr-bar { height: .5rem; border-radius: 999px; background: var(--gray-200); overflow: hidden; min-width: 6rem; }
    .dark .gr-bar { background: rgba(255,255,255,.12); }
    .gr-bar > span { display: block; height: 100%; background: var(--primary-500); }
    .gr-link { color: var(--primary-600); font-weight: 600; text-decoration: none; word-break: break-all; }
    .gr-link:hover { text-decoration: underline; }
    .gr-ok { color: var(--success-600); font-weight: 700; }
    .gr-warn { color: var(--warning-600); font-weight: 700; }
    .gr-bad { color: var(--danger-600); font-weight: 700; }
    .gr-list { list-style: none; margin: 0; padding: 0; display: grid; gap: .375rem; }
    .gr-list li { display: flex; flex-wrap: wrap; gap: .5rem .75rem; align-items: baseline; border: 1px solid var(--gray-200); border-radius: .5rem; padding: .5rem .75rem; font-size: .875rem; }
    .dark .gr-list li { border-color: rgba(255,255,255,.1); }
    .gr-stats { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); }
    .gr-stat { border: 1px solid var(--gray-200); border-radius: .75rem; padding: .625rem .75rem; }
    .dark .gr-stat { border-color: rgba(255,255,255,.1); }
    .gr-stat strong { display: block; font-size: 1.25rem; font-variant-numeric: tabular-nums; }
    .gr-stat span { color: var(--gray-500); font-size: .75rem; }
    .gr-log { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .8125rem; white-space: pre-wrap; word-break: break-word; margin: 0; max-height: 28rem; overflow: auto; background: var(--gray-50); border-radius: .5rem; padding: .75rem; }
    .dark .gr-log { background: rgba(255,255,255,.04); }
    .gr-preview { border: 1px solid var(--gray-300); border-radius: .5rem; background: #fff; width: 100%; height: 34rem; }
    .gr-preview.is-mobile { width: 375px; max-width: 100%; }
    .gr-stack { display: grid; gap: 1rem; }
    .gr-row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
</style>
@endonce
