# Codex Project Instructions

This repository is edited from more than one machine. Before changing code, Codex should:

1. Read `docs/codex-handoff.md`.
2. Check `git status --short --branch`.
3. Avoid overwriting uncommitted user changes.
4. Prefer small, focused commits or clearly documented working changes.
5. After any meaningful change, update `docs/codex-handoff.md` with:
   - what changed,
   - what was verified,
   - what still needs attention,
   - any environment assumptions.

Environment files such as `.env` should not be committed. If behavior depends on environment values, document the key names only, not secrets.

## Public pages

- Keep public HTML, inline scripts and styles, shared partials and directly served assets free of developer comments, AI/tool attribution and debugging output. Preserve required license notices.
- Keep useful implementation notes in PHP or Blade comments (outside verbatim blocks). Check what reaches the browser, including Alpine attributes and JS fragments included from Blade.
- Run `npm run build` before release. It checks public templates and static files before Vite and generated assets afterwards. Fix failures before publishing. Do not add runtime comment stripping or extra minification.
