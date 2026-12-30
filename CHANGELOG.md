# Changelog

All notable changes to TogglMultiTimerMcp (`togglmultitimer`). The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [semantic versioning](https://semver.org/).

## [Unreleased]

## [0.3.0] - 2026-12-30

### Added
- Ready for Homebrew (the cask itself is not available yet): in a cask, `self-update` changes nothing and names the
  `brew` command (common package 0.6.0).
- The service stops itself, with its running timers stopped and booked, within about 4 seconds after its own file is
  removed or replaced (service package 0.5.0).
- An open `togglmultitimer mcp` session keeps working when an update removes or replaces its file, also a session that was
  quiet until then (service package 0.5.1).
- The tests run on PHP 8.6 too.

### Changed
- `serve:stop` waits until the service is gone, at most a minute, and fails when it still runs; it said "Stopped" after 5
  seconds, whatever happened. It succeeds when nothing runs, and works before `setup`.
- The license is MIT, see `LICENSE`, which is in the release too. It was `proprietary`.

### Fixed
- `self-update` with a running service ends it cleanly: its timers are stopped and booked, and `self-update` says so. This
  was the known problem of 0.2.2. The update to this version still runs the old updater, so run
  `togglmultitimer serve:stop` before that one.

## [0.2.3] - 2026-12-29

### Changed
- Versions are plain, without a build number: `togglmultitimer --version` shows `0.2.3`, and a local build `0.2.4-dev`.
  An installed version with a build number updates as before (common package 0.5.0).

## [0.2.2] - 2026-12-28

### Changed
- `self-update` goes through the `gh` CLI first when it is installed and logged in: GitHub then allows 5,000 requests an
  hour instead of 60 per internet address. Without `gh` or a login it works as before, and when that limit is reached it
  says until when (common package 0.4.0). The update to this version still runs the old updater.
- TUI package 0.5.0; nothing changes on the screen.

### Fixed
- The service keeps running when you close the terminal it was started from, also with the timer screen open there; it
  stopped before, and with it the timers of every workspace. Closing the screen still stops the timers of the workspace
  whose tab is open (service package 0.4.1).

### Known problem
- When the service runs during `self-update`, expect it to end uncleanly, at later updates too, and `self-update` does not
  say so. Its running timers are stopped and booked at the next start, at the last moment the service noted (at most about a
  minute early). Run `togglmultitimer serve:stop` before `self-update` to stop and book them cleanly. This was so before
  this version, and is not fixed yet.

## [0.2.1] - 2026-12-28

### Changed
- A workspace tab lists the day's stopped timers newest first (they were oldest first). `timer.list`, the MCP tool
  `timers_list` and the CLI keep their order.
- The selection on a workspace tab stays on its timer when the list changes (a timer starts, stops, is loaded from
  Toggl or gets another start); it used to stay on the row. A timer you start with `n` is selected.

## [0.2.0] - 2026-12-21

### Added
- The order of the workspaces: `workspace.move` (Settings: Shift+Up/Down or `K`/`J`); `workspace.list` follows it.
- AI activity per workspace: the service keeps the last 50 MCP calls of each workspace in memory (no arguments),
  `activity.list` and the `activity` event.

### Changed
- The dev build (a checkout with `APP_ENV=local`) keeps its service socket in `~/.dev/togglmultitimer/` (a worktree:
  `togglmultitimer-<hash>.sock`), so a deep checkout no longer fails with "the socket path is too long". The PHAR
  keeps `~/.togglmultitimer/run/` (service package 0.3.0).
- A workspace tab's timer list uses the full width: the description and Toggl columns share what is left (the Toggl
  column what it needs, at most half). In a Toggl workspace a timer takes two lines, its Toggl project, then its
  task; Selected shows them on two lines too.
- Settings no longer asks for a Toggl workspace id, as `mdvrc timers`: only the token, and the workspace books into
  the token's default Toggl workspace (the `--toggl-workspace` option of `workspace:add` stays).
- The timer screen has a tab per workspace, in the order set in Settings and with `●N` when timers run, then
  Settings (the former Workspaces tab). A workspace's tab works as `mdvrc timers`: Running, the day, Selected and
  the AI calls on that workspace. `w` is gone. Closing the screen stops the timers of the workspace whose tab is
  open; on Settings it stops none.
- The service commands are grouped, as the suite decided: `serve` is now `serve:start`, `stop` is now
  `serve:stop` and `status` is now `serve:status` (service package 0.2.0). Scripts that call the old names need the
  new ones; a client starts the service with `serve:start` by itself.
- TUI package 0.3.0.

## [0.1.1] - 2026-12-19

### Changed
- The code is grouped under `app/TogglMultiTimer` (Server, Workspaces, Timers, Booking, Toggl, Mcp, Tui, Lifecycle),
  as the gateway's; the tests mirror it. No change in behaviour.
- Service package 0.1.3 (its `service:install` fix for a built PHAR; togglmultitimer has no launchd agent, so it
  changes nothing here).

### Fixed
- `self-update` did not say that it stopped the service (and booked running timers): after the swap its stop call
  can fail on a class of the new PHAR while the service did stop. A socket that goes away now counts as stopped.

## [0.1.0] - 2026-12-16

### Added
- Workspaces side by side, each with its own Toggl token (checked with Toggl, kept encrypted), Toggl workspace and
  closing time, or booking locally without Toggl (`workspace:*`).
- The service (`togglmultitimer serve`): started by the first command or MCP call and kept running, SQLite with
  numbered schema steps, the service API v1 for the MCP server, the CLI and the timer screen.
- Timers per workspace with mdvrc's rules: start, log (without running a timer), update, stop, discard, book, tracked
  time; a local workspace books on stop.
- Toggl per workspace: projects and tasks cached first, booking on stop, changes of booked timers sent to Toggl,
  loading a day's entries.
- Timers stop at each workspace's closing time, when the last timer screen of a workspace closes, and before the
  service ends; after a crash, at the last moment it ran.
- The MCP server (`togglmultitimer mcp`): workspace tools first, the timer tools after `workspace_start`
  (`tools/list_changed`); `skill:show` and `skill:install`.
- The timer screen (`togglmultitimer tui`).
- `self-update` stops the service afterwards, which stops and books running timers first.

[Unreleased]: https://github.com/theVosCache/mcp-suite-toggl-multi-timer-mcp/compare/0.3.0...HEAD
[0.3.0]: https://github.com/theVosCache/mcp-suite-toggl-multi-timer-mcp/compare/0.2.3...0.3.0
[0.2.3]: https://github.com/theVosCache/mcp-suite-toggl-multi-timer-mcp/compare/0.2.2...0.2.3
[0.2.2]: https://github.com/theVosCache/mcp-suite-toggl-multi-timer-mcp/compare/0.2.1...0.2.2
[0.2.1]: https://github.com/theVosCache/mcp-suite-toggl-multi-timer-mcp/compare/0.2.0...0.2.1
[0.2.0]: https://github.com/theVosCache/mcp-suite-toggl-multi-timer-mcp/compare/0.1.1...0.2.0
[0.1.1]: https://github.com/theVosCache/mcp-suite-toggl-multi-timer-mcp/compare/0.1.0...0.1.1
[0.1.0]: https://github.com/theVosCache/mcp-suite-toggl-multi-timer-mcp/releases/tag/0.1.0
