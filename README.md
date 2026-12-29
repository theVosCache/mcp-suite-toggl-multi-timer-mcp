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

Updates: `togglmultitimer self-update`, through the `gh` CLI when it is installed and logged in. Run
`togglmultitimer serve:stop` first when timers run: it stops and books them. Without it the running service ends uncleanly
and `self-update` does not say so; its timers are stopped and booked at the next start.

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
(`togglmultitimer serve:stop`, logout or shutdown): it stops and books every running timer first. `self-update` ends it
uncleanly for now (see Install). After a
crash, the next start stops what was left at the last minute the service ran.

## Commands
`setup`, `serve:start|stop|status`, `workspace:add|update|remove|list|token`, `timer:start|stop|list`, `catalog:search|refresh`,
`tui`, `mcp`, `skill:show|install`, `self-update`, `build`.

## License

MIT, see [LICENSE](LICENSE).
