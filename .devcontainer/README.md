# Running the HV CRM demo in a Codespace

1. On github.com open this repo, then **Code > Codespaces > Create codespace on master**.
2. Wait for setup (about 3 to 5 minutes the first time). The CRM opens in a new tab.
   If it doesn't, open the **Ports** tab and click the globe next to port 8000.
3. Sign in with a demo account from `DEMO.md`, for example `manager.delhi@demo.test`.
   Admin/director accounts need an email code: run `grep -o '[0-9]\{6\}' storage/logs/laravel.log | tail -1` in the terminal.

The link is private to your GitHub account. To let someone else open it, right-click
port 8000 in the Ports tab > Port visibility > Public, and switch it back after the demo.
The Codespace stops after 30 minutes idle; reopen it from Code > Codespaces and it restarts.
Demo data only: never put real client data in a Codespace.
