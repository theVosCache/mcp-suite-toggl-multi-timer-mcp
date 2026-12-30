# CLAUDE.md

## What this is
TogglMultiTimerMcp (`togglmultitimer`, `thevoscache/mcp-suite-toggl-multi-timer-mcp`): timers in workspaces that run
side by side, booked into each workspace's own Toggl or locally, with an MCP server, a TUI and a CLI on one service. A
sub-project of the mcp-suite workspace (`../../`, `theVosCache/mcp-suite-workspace`). Read its design
`../../docs/toggl-multi-timer/plan/timers.md` (the user's decisions) and its build plan `../../docs/toggl-multi-timer/build_plan/toggl_multi_timer/`
(phases, start requirements, validation points; the service API in `service_api_v1.md`) before working here. The
suite's rules are in `../../docs/code_standards.md` and `../../docs/design_choices.md`.

## Working rules (from the user)
- Commit and push only when asked. Conventional Commit messages.
- Short, plain answers. Say what was verified and what was not.
- No secrets in config files, docs, logs, answers or events. A Toggl token lives only in the secret store and is
  never returned by any method.
- The stdout of `togglmultitimer mcp` is the MCP protocol: nothing else is written there.
- Tests never reach Toggl: a fake `TogglClient`, `Http::fake()` (stray requests are refused), a temporary home per
  test.
- Workspaces are isolated: every timer, catalog and booking query takes its workspace.

## Commands
- `./vendor/bin/pest` and `composer check` (Pint, Larastan level 8, Rector dry-run) must pass before anything is
  reported as done. CI runs both on PHP 8.3, 8.4, 8.5 and 8.6.
- `./vendor/bin/pint` formats; `./vendor/bin/rector` applies Rector's changes (never in CI).
- `php togglmultitimer build` builds the PHAR: `X.Y.Z` on a clean checkout of that version tag, otherwise the next
  patch as `X.Y.Z-dev`. Install a local build with `mv`, never `cp` over the running one: the service then cannot
  load the classes it still needs, and may not stop and book its timers.
- A checkout's `php togglmultitimer setup` writes the checkout's own `.env`; tests run setup in-process.
- The dev build is `APP_ENV=local` (in the checkout's `.env`, see `.env.example`): its data stays in
  `storage/togglmultitimer`, its socket goes in `~/.dev/togglmultitimer/` (a worktree: `togglmultitimer-<hash>.sock`),
  as the suite decided (`../../docs/plan/socket_paths.md`). Tests run as `testing` (phpunit and every process they
  start) and keep their temporary home's `run/`.

## Layout
Laravel Zero's own folders stay where they are: `app/Commands` (every command), `app/Console`, `app/Providers`. The
tool's code is under `app/TogglMultiTimer` (user, 2026-12-18, as the gateway's); the tests mirror it
(`tests/Unit/TogglMultiTimer`, `tests/Feature/TogglMultiTimer`), and the Commands tests, `tests/Support` and the
strict-types test stay where they are.
```
app/TogglMultiTimer/
  TogglMultiTimer.php  who the tool is (`Tool`), for the packages
  Server/       the background service (`serve:start`): its definition and state, API methods (`Methods/`), the SQLite
                database and schema steps (`Database/`) and its log (`Logs/`)
  Workspaces/   workspaces and their settings
  Timers/       the timer rules (`TimerKeeper`), the timers table, tracked time, project resolving
  Booking/      where a stopped timer is booked: local or Toggl
  Toggl/        the Toggl client, the project cache per workspace, loading a day
  Mcp/          `togglmultitimer mcp`: the server, the session (`Session/`) and the tools (`Tools/`)
  Tui/          `togglmultitimer tui`: screen, data, backend, and the tabs (`Tabs/`: a tab per workspace, Settings)
  Lifecycle/    hooks into the common package: setup and after-update
```

## Conventions
- PHP 8.3 to 8.6: `config.platform.php` is 8.3.0; no 8.4-only language features. `declare(strict_types=1)` in every
  file (a test checks it). Classes are `final` unless they are meant to be extended.
- `laravel/mcp` is the only MCP library; what it lacks is added on top of it.
- Shared parts come from the packages (`thevoscache/mcp-suite-common`, `-service`, `-tui`), never copied. Their
  providers are listed in `config/app.php`.
- No launchd agent: the first command or MCP call starts the service (`ServiceClient`), and it keeps running.
- Tests: every test gets its own home (`$this->home`, `TOGGLMULTITIMER_HOME`, under `/tmp` so socket paths stay
  short); setup counts as done (`phpunit.xml.dist`). Real processes through `Tests\Support\Processes`. Every service
  API method has a test through a real socket.
