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

Updates: `togglmultitimer self-update` (it stops the service, which stops and books running timers first).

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
`togglmultitimer tui [workspace]`: the running timers of one workspace on top, one day below, with the day's total,
booked and tracked time. Keys: `w` workspace, `n` new, `s` stop, `e` edit, `b` book, `B` book the day, `d` discard,
`[` `]` day, `t` today, `r` refresh Toggl, `R` load the day from Toggl, Tab to the workspaces, Esc twice to quit.
Closing the screen stops and books the shown workspace's timers (unless another screen still shows it); timers of
other workspaces keep running.

## When timers stop
At the workspace's closing time, when the last timer screen of that workspace closes, and whenever the service ends
(`togglmultitimer stop`, `self-update`, logout or shutdown): it stops and books every running timer first. After a
crash, the next start stops what was left at the last minute the service ran.

## Commands
`setup`, `status`, `workspace:add|update|remove|list|token`, `timer:start|stop|list`, `catalog:search|refresh`,
`tui`, `mcp`, `serve`, `stop`, `skill:show|install`, `self-update`, `build`.
