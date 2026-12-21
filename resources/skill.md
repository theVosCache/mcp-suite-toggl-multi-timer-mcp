---
name: togglmultitimer
description: Keep the user's timers with TogglMultiTimerMcp (the togglmultitimer MCP server): start a workspace, then start, log, update, stop and list timers, booked into that workspace's Toggl or locally. Use it when the user asks to start, stop or log a timer, or asks what timers run, in any of their workspaces.
---

# TogglMultiTimerMcp

The user's timers live in **workspaces** that run side by side (for example `epartment`, `conneqt`, `private`). Each
workspace has its own Toggl token, Toggl workspace and cache of projects and tasks, or books locally without Toggl.
Workspaces are isolated: a session works in one at a time.

## Start a workspace first
- `workspaces_list`: the workspaces, how each books, whether Toggl is set up, how many timers run.
- `workspace_start` with the slug. Ask the user which workspace when it is not clear. The timer tools are listed after
  it; a second call switches to another workspace.

## Timers (in the started workspace)
- `timer_start`: only when the user asks. One plain line as description (3 to 200 characters, no markdown), such as
  "Lankhorst - LAN-1200 - Stock sync fixed". Start now, or at the HH:MM the user gave. Keep the returned id (tm-…).
- `timer_log`: time that already happened, with a start and an end, without running a timer.
- `timer_update`: change a timer the user named (description, start, end of a stopped one, project, task, billable).
- `timer_stop`: stop a timer the user named, now or at the end they gave. It is booked at once when it can be.
- `timer_discard`: remove a timer the user named and asked to remove (not one booked in Toggl).
- `timers_list`: the running timers and a day's timers. `tracked` and `overlap` are for display only: never book
  `tracked`.
- `toggl_projects`: the Toggl projects and tasks of a Toggl workspace (from a cache). `refresh` only when the user
  asks for fresh Toggl data.

## Booking
- A Toggl workspace books a stopped timer into its own Toggl workspace when the timer has a Toggl project **and**
  task. Without them it stays unbooked; add them with `timer_update`, then the user books it in the timer screen.
- A local workspace books a stopped timer here at once, without project or task (those come only from Toggl).

## Rules
- Never stop, change or discard a timer the user did not name.
- Times are the user's local time; HH:MM means today, never in the future.
- Timers stop at the workspace's closing time, when the user's timer screen closes with that workspace's tab open, and when the
  service ends.
- Never set up workspaces or Toggl tokens: the user does that with `togglmultitimer workspace:add` and
  `togglmultitimer workspace:token`.
