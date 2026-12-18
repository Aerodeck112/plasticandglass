@once
<style>
    .pg-ai-admin { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; }
    .pg-ai-admin__meta { display: grid; gap: .75rem 1.5rem; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); margin: 0; font-size: .875rem; }
    .pg-ai-admin__meta dt { color: var(--gray-500); font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; }
    .pg-ai-admin__meta dd { margin: .125rem 0 0; font-weight: 600; }
    .pg-ai-admin__empty, .pg-ai-admin__muted { color: var(--gray-500); font-size: .875rem; margin: 0; }
    .pg-ai-admin__log { list-style: none; margin: 0; padding: 0; display: grid; gap: .75rem; }
    .pg-ai-admin__msg { border: 1px solid var(--gray-200); border-radius: .75rem; padding: .625rem .875rem; max-width: 52rem; background: #fff; }
    .dark .pg-ai-admin__msg { border-color: rgba(255,255,255,.1); background: rgba(255,255,255,.04); }
    .pg-ai-admin__msg--visitor, .pg-ai-admin__msg--user { border-left: 4px solid var(--primary-500); }
    .pg-ai-admin__msg--operator { border-left: 4px solid var(--success-500); }
    .pg-ai-admin__msg--assistant { border-left: 4px solid var(--gray-400); }
    .pg-ai-admin__head { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; font-size: .8125rem; color: var(--gray-500); }
    .pg-ai-admin__head strong { color: var(--gray-950); }
    .dark .pg-ai-admin__head strong { color: #fff; }
    .pg-ai-admin__text { margin-top: .25rem; white-space: pre-wrap; overflow-wrap: anywhere; font-size: .9375rem; }
    .pg-ai-admin__note { margin: .375rem 0 0; font-size: .8125rem; color: var(--warning-600); }
    .pg-ai-admin__photos { margin: 0; padding-left: 1.25rem; font-size: .875rem; }
    .pg-ai-admin__row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
    .pg-ai-admin__composer { display: grid; gap: .5rem; }
    .pg-ai-admin__textarea { width: 100%; min-height: 5.5rem; border: 1px solid var(--gray-300); border-radius: .5rem; padding: .6rem .75rem; font: inherit; font-size: .9375rem; background: #fff; color: inherit; }
    .dark .pg-ai-admin__textarea { background: rgba(255,255,255,.05); border-color: rgba(255,255,255,.15); }
    .pg-ai-admin__proposal { margin-top: .625rem; border: 1px dashed var(--primary-500); border-radius: .5rem; padding: .625rem .75rem; display: grid; gap: .5rem; }
    .pg-ai-admin__proposal pre { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; font: inherit; font-size: .875rem; max-height: 16rem; overflow: auto; }
    .pg-ai-admin__table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .pg-ai-admin__table th, .pg-ai-admin__table td { text-align: left; padding: .4rem .6rem; border-bottom: 1px solid var(--gray-200); vertical-align: middle; }
    .dark .pg-ai-admin__table th, .dark .pg-ai-admin__table td { border-color: rgba(255,255,255,.1); }
    .pg-ai-admin__table th { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--gray-500); }
    .pg-ai-admin__num { text-align: right !important; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .pg-ai-admin__bar { height: .5rem; border-radius: 999px; background: var(--gray-200); overflow: hidden; min-width: 6rem; }
    .dark .pg-ai-admin__bar { background: rgba(255,255,255,.12); }
    .pg-ai-admin__bar > span { display: block; height: 100%; border-radius: 999px; background: var(--primary-500); }
    .pg-ai-admin__bar--warn > span { background: var(--warning-500); }
    .pg-ai-admin__bar--over > span { background: var(--danger-500); }
    .pg-ai-admin__budgets { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); }
    .pg-ai-admin__budget { display: grid; gap: .25rem; font-size: .875rem; }
    .pg-ai-admin__budget strong { font-size: 1.125rem; }
    .pg-ai-admin__stats { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); }
    .pg-ai-admin__stat { border: 1px solid var(--gray-200); border-radius: .75rem; padding: .75rem 1rem; background: #fff; }
    .dark .pg-ai-admin__stat { border-color: rgba(255,255,255,.1); background: rgba(255,255,255,.04); }
    .pg-ai-admin__stat span { display: block; font-size: .75rem; color: var(--gray-500); text-transform: uppercase; letter-spacing: .04em; }
    .pg-ai-admin__stat strong { font-size: 1.375rem; }
</style>
@endonce
