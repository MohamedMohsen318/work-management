@once
<style>
    /* Shared by the rich text display and editor surfaces. */
    .rich-text, .rich-content { line-height: 1.65; overflow-wrap: anywhere; }
    .rich-text :is(p, ul, ol, blockquote, pre, h2, h3), .rich-content :is(p, ul, ol, blockquote, pre, h2, h3) { margin: 0 0 .6em; }
    .rich-text :is(p, li, blockquote, h2, h3), .rich-content :is(p, li, blockquote, h2, h3) { unicode-bidi: plaintext; text-align: start; }
    .rich-text > :last-child, .rich-content > :last-child { margin-bottom: 0; }
    .rich-text ul, .rich-content ul { list-style: disc; padding-inline-start: 1.5em; }
    .rich-text ol, .rich-content ol { list-style: decimal; padding-inline-start: 1.5em; }
    .rich-text h2, .rich-content h2 { font-size: 1.15em; font-weight: 700; }
    .rich-text h3, .rich-content h3 { font-size: 1.05em; font-weight: 700; }
    .rich-text blockquote, .rich-content blockquote { border-inline-start: 3px solid #d1d5db; padding-inline-start: .9em; color: #4b5563; }
    .rich-text pre, .rich-content pre { background: #f3f4f6; border-radius: .5rem; padding: .6em .8em; overflow-x: auto; white-space: pre-wrap; direction: ltr; text-align: left; unicode-bidi: normal; }
    .rich-text code, .rich-content code { background: #f3f4f6; border-radius: .25rem; padding: 0 .25em; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .9em; }
    .rich-text pre code, .rich-content pre code { background: none; padding: 0; }
    .rich-text a, .rich-content a { color: #14783f; text-decoration: underline; }

    .rich-editor { border: 1px solid #d1d5db; border-radius: .5rem; background: #fff; }
    .rich-editor:focus-within { box-shadow: 0 0 0 2px #b6f03c; }
    .rich-editor--error { border-color: #ef4444; }
    .rich-editor [hidden] { display: none !important; }
    .rich-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem; padding: .35rem; border-bottom: 1px solid #e5e7eb; background: #f9fafb; border-radius: .5rem .5rem 0 0; }
    .rich-toolbar button { min-width: 2rem; height: 2rem; padding: 0 .5rem; border-radius: .375rem; font-size: .8rem; font-weight: 600; color: #374151; }
    .rich-toolbar button:hover:not(:disabled) { background: #e5e7eb; }
    .rich-toolbar button[aria-pressed="true"] { background: #b6f03c; color: #14532d; }
    .rich-toolbar button:disabled { opacity: .4; cursor: default; }
    .rich-toolbar [data-cmd="bold"] { font-weight: 800; }
    .rich-toolbar [data-cmd="italic"] { font-style: italic; }
    .rich-toolbar [data-cmd="underline"] { text-decoration: underline; }
    .rich-toolbar [data-cmd="strike"] { text-decoration: line-through; }
    .rich-sep { width: 1px; align-self: stretch; margin: .2rem .15rem; background: #e5e7eb; }
    .rich-editor .rich-content { min-height: 9rem; max-height: 28rem; overflow-y: auto; padding: .6rem .75rem; font-size: .875rem; outline: none; }
    .rich-editor textarea { border: 0; border-radius: .5rem; }
</style>
@endonce
