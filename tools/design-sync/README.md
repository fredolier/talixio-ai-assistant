# Design system sync

Builds the « Talixio » design system (a claude.ai artifact of the *Design System* type) from this application's code, so
that mock-ups made in Claude use the real colours, sizes, fonts and components. The code is the only source: the page is
read-only (`"editing": "code"`), and a change is made here, then sent again.

```
node tools/design-sync/build.mjs <out dir>          # writes <out dir>/project/
SHOTS=<dir> node tools/design-sync/build.mjs <out>  # the same, with a picture of each preview, light and dark
```

It needs Playwright, like the browser tests, and sends nothing anywhere. It stops with an error when a preview does not
look like the application: each one is drawn twice, with the full `app.css` and with the reduced `bundle.css`, in both
themes, and the computed styles must be the same.

| File | Role |
| --- | --- |
| `build.mjs` | the build and its check |
| `css.mjs` | reads the rules and the custom properties of `web/public/app.css` |
| `tokens.mjs` | sorts the `:root` tokens into families, with a usage note for each |
| `components.mjs` | the components: guide, preview markup, properties |
| `README.brand.md`, `cover.html` | the brand book and the cover, copied as they are |

The guides are in French: that is the interface's language.

## After a change to the design

1. A new token in `:root`: give it its family and its note in `tokens.mjs`. A new or changed component: its preview in
   `components.mjs`, with the markup the application really writes.
2. Run the build, and look at the pictures.
3. Ask Claude Code to update the artifact « Talixio » (its owner's session): `list_files`, then send the files of
   `<out dir>/project/` that changed under the same paths. Keep the artifact's own `project/design-system.json` (it holds
   the ids of the uploaded logos, which the build does not know) and change only its `lastChange`.
