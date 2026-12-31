# 021. Rules for coding agents: one source, short path-scoped rules, a fixer hook

Status: Accepted (2026-12-26)

## Context

Several AI assistants work here (Claude Code, Copilot, Cursor, Codex), and each reads its instructions from its own place. Agents that haven't loaded the conventions fall back on habits this repository rejects. Always-loaded instructions cost context on every task and are followed less well as they grow, and copies drift apart.

## Decision

- **One source.** [`AGENTS.md`](../../AGENTS.md) holds the repository's rules, and [`docs/php-conventions.md`](../php-conventions.md) holds the full set of PHP and Yii rules. Neither repeats what tools enforce.
- **Always loaded, and short.** `CLAUDE.md` imports `AGENTS.md`, and together they stay under about 200 lines.
- **Short rules by path.** `.claude/rules/` holds a few files with `paths:` frontmatter, covering only what no tool checks.
- **Pointers for other tools.** `.cursor/rules/`, `.github/copilot-instructions.md` and `.github/instructions/` point to the files above instead of copying them.
- **A hook instead of style prose.** `.claude/settings.json` runs PHP-CS-Fixer in the `api` container on each PHP file Claude edits.

## Consequences

- Style needs no instructions: the hook fixes it, and `composer check` catches the rest.
- A path-scoped rule doesn't load while an agent is planning, so `AGENTS.md` keeps a one-line summary of each.
