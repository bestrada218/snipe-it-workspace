# Guidance for AI coding assistants

| File | When it loads |
| --- | --- |
| `AGENTS.md` | Always. `CLAUDE.md` only imports it, because Claude Code ignores `AGENTS.md` when a `CLAUDE.md` exists. |
| `.ai/rules/*.md` | When a file matching the `paths` header of the rule is read or edited. `.claude/rules` is a link to this folder. |

All of it is written by hand. Snipe-IT generates these files with Laravel Boost; this project does not, because the generated text described tools and versions that are not used here.

- Do not run `boost:install` or `boost:update`: they add that text back to `AGENTS.md` and `CLAUDE.md`.
- When merging a Snipe-IT release, keep our `AGENTS.md`, `CLAUDE.md` and this file, and leave `.ai/guidelines/`, `.ai/rules/boost/` and `.ai/rules/index.md` deleted. Do review what changed upstream in the other rules.

## What to write

- Only what cannot be seen in the code, with the reason, so it is clear when the rule does not apply.
- Something every session needs goes in `AGENTS.md`; something about one area goes in a rule with its `paths`.
- If a tool can check it (Pint, PHPStan, a test, CI), prefer the tool.
