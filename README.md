# TogglMultiTimerMcp

`togglmultitimer` keeps timers in **workspaces** that run side by side. Each workspace has its own Toggl token, Toggl
workspace and cache of projects and tasks, or books its timers locally without Toggl. Workspaces are isolated from
each other. An AI uses it through the MCP server (`togglmultitimer mcp`), you through the timer screen
(`togglmultitimer tui`) and the CLI. One service per user owns the data (SQLite, an encrypted secret store); the first
command or MCP call starts it and it keeps running.

Part of the mcp-suite. Design and decisions: `docs/toggl-multi-timer/plan/timers.md` in the workspace repository; build plan:
`docs/toggl-multi-timer/build_plan/toggl_multi_timer/`.

## Install
Download the `togglmultitimer` PHAR from the latest release, put it on your `PATH` (for example
`/usr/local/bin/togglmultitimer`, `chmod +x`) and run:

```bash
togglmultitimer setup
```

Updates: `togglmultitimer self-update`, through the `gh` CLI when it is installed and logged in. It stops the running
service, which stops and books the running timers first, and says so. The next command or MCP call starts the new version.

The service also stops itself, in the same way, within about 4 seconds after its file is removed or replaced. To put a
file in place yourself (a download or a local build), use `mv`, not `cp` over the old one: after a `cp` the service may
not be able to stop and book its timers.

### With Homebrew
**Not available yet.** `togglmultitimer` will be a cask in the tap `theVosCache/homebrew-tap`. Homebrew then does the
updates (`brew upgrade --cask togglmultitimer`), and `self-update` only says so. An upgrade or uninstall stops the service
first, which stops and books the running timers.

To move from a file of your own, such as `~/.bin/togglmultitimer`:

1. Stop the service: `togglmultitimer serve:stop`. This stops and books the running timers.
2. Remove the old file, or it may stay the first one on your `PATH`: `rm ~/.bin/togglmultitimer`.
3. Install the cask.
4. Where an AI client has the full path of the old file, change it to `togglmultitimer`. Then restart your AI sessions.

Your workspaces, timers and tokens stay: they are in `~/.togglmultitimer`. There is no launchd agent to install again.

## Workspaces
```bash
togglmultitimer workspace:add epartment --name=Epartment --booking=toggl
togglmultitimer workspace:token epartment
togglmultitimer workspace:add private --booking=local --closing-time=
togglmultitimer workspace:list
```

- `--booking=toggl` books a stopped timer into Toggl when it has a Toggl project and task; `--booking=local` books it
  here at once, without project or task.
- `workspace:token` asks for the Toggl API token hidden (Toggl: Profile settings, API Token), checks it with Toggl
  and keeps it encrypted (`~/.togglmultitimer/secrets.json`, key in `secret.key`). It is never shown again.
- `--toggl-workspace` picks the Toggl workspace; by default the token's default workspace.
- `--closing-time` (default 17:00) stops the workspace's running timers at that time; empty turns it off.

## The AI side (MCP)
Register `togglmultitimer mcp` where you want it; the tool works the same either way:

- Directly in Claude Code: `claude mcp add --scope user togglmultitimer -- togglmultitimer mcp`
- Behind mcp-gateway: `mcp-gateway server:add togglmultitimer --stdio=togglmultitimer --arg=mcp`, and add it to a
  profile.

A session first sees `workspaces_list` and `workspace_start`; after `workspace_start` it gets the timer tools
(`timers_list`, `toggl_projects`, `timer_start`, `timer_log`, `timer_update`, `timer_stop`, `timer_discard`), which
work in that workspace only. `togglmultitimer skill:install` installs the skill that explains them to Claude Code.

## The timer screen
`togglmultitimer tui [workspace]`: a tab per workspace, in the order set in Settings (with `●N` when N timers run),
then **Settings**. A workspace's tab works as `mdvrc timers`: its running timers on top, one day's stopped timers
below (newest first) with the day's total, booked and tracked time, the selected timer and the AI calls on that
workspace. The selection stays on its timer when the list changes. Keys: `n` new, `s` stop,
`e` edit, `b` book, `B` book the day, `d` discard, `[` `]` day, `t` today, `r` refresh Toggl, `R` load the day from
Toggl, Tab and Shift+Tab between tabs, Esc twice to quit. Settings: add, edit (name, closing time),
`k` the Toggl token (typed hidden), `d` remove, Shift+Up/Down or `K`/`J` move a workspace (the tab order).
Closing the screen stops and books the timers of the workspace whose tab is open (unless another screen has it open);
timers of other workspaces keep running. Closed on Settings, it stops none.

## When timers stop
At the workspace's closing time, when the last timer screen that has that workspace's tab open closes, and whenever the service ends
(`togglmultitimer serve:stop`, `self-update`, its file removed or replaced, logout or shutdown): it stops and books every
running timer first. After a crash, the next start stops what was left at the last minute the service ran.

When the service ends, it starts no new booking after 10 seconds. When Toggl does not answer, the timers are stopped all
the same, but not booked, and the end takes longer (about 20 seconds in a test): book them later in the timer screen (`b`,
or `B` for the day). `serve:stop` waits until the service is gone, at most a minute, and fails when it still runs.

## Commands
`setup`, `serve:start|stop|status`, `workspace:add|update|remove|list|token`, `timer:start|stop|list`, `catalog:search|refresh`,
`tui`, `mcp`, `skill:show|install`, `self-update`, `build`.

## License

MIT, see [LICENSE](LICENSE).
