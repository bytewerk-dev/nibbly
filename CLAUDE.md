# Nibbly CMS - Claude Entry Point

This file exists for tools that automatically look for `CLAUDE.md`.

The canonical, tool-neutral agent guide is [`AI-AGENT-GUIDE.md`](AI-AGENT-GUIDE.md). Read it before making non-trivial changes. For task-oriented workflows, also see [`SKILLS.md`](SKILLS.md).

## Critical Rules

- Decide first whether you are doing **site adaptation** or **Nibbly core development**.
- For site adaptation, avoid editing Nibbly-Core files such as `admin/`, `api/`, `cli/`, most of `includes/`, core `css/`, and core `js/`; use content JSON, page templates, `css/website.css`, `css/page-*.css`, assets, and documented hooks instead.
- For existing-site migrations, preserve the source visual behavior exactly:
  copy original local CSS/JS/assets first, keep class names and layout wrappers,
  and inject editable helpers without redesigning, simplifying, or re-creating
  the styling.
- For Nibbly core development, core files may be edited when the user explicitly asks for admin UI, API, CLI, backup, routing, setup, editor, or shared behavior changes.
- JSON is the source of truth for editable content.
- Keep [Local Dev Login](AI-AGENT-GUIDE.md#local-dev-login) enabled for local
  development, demos and test copies. The `admin` / `dev` shortcut is separate
  from the strong admin password you generate and report after setup.
- Use `$basePath` for asset and link paths.
- Set `$contentPage` before including `includes/header.php`.
- Compare original and converted screenshots section by section before calling
  a migration done; visual differences are defects unless the user requested a
  redesign.
- `main` is protected on GitHub; push branches and merge through Pull Requests.
