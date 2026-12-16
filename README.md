# TogglMultiTimerMcp

`togglmultitimer` keeps timers in **workspaces** that run side by side. Each workspace has its own Toggl token, Toggl
workspace and cache of projects and tasks, or books its timers locally without Toggl. An AI uses it through the MCP
server (`togglmultitimer mcp`), you through the TUI (`togglmultitimer tui`) and the CLI. One service per user owns the
data; the first command or MCP call starts it.

Part of the mcp-suite. Design: `docs/plan/timers.md` in the workspace repository.

## Install
Download the `togglmultitimer` PHAR from the latest release, put it on your `PATH` (for example
`/usr/local/bin/togglmultitimer`) and run:

```bash
togglmultitimer setup
```

Updates: `togglmultitimer self-update`.
