# Expo day: keeping the demo awake

Free tiers sleep when idle. First request after a sleep can take 30-60 seconds,
which looks like a broken site in front of a judge.

## Before the demo
1. Open `https://<domain>/api/index.php?action=health` 10 minutes before, then again 2 minutes before.
2. Open the site itself once so the HTML and `assets/app.js` are warm.
3. Keep one tab open on the market page; do not close the browser between visitors.

## During the demo
- If the site looks frozen, it is probably cold-starting: wait, do not refresh repeatedly.
- Have a screenshot set on the phone as a fallback (market, charity map, diagnosis result).

## If it stays down
- Railway dashboard -> the service -> Deploy logs: the entrypoint prints `[gh] database reachable`
  and `[gh] applying schema` on boot, so a failure is visible there.
- Restart the service from the dashboard; data lives in the MySQL service, not in the container.

## Cost guard
- The free plan includes $5 of monthly usage credit. A demo site sits inside it, but check
  the usage graph after the expo and stop the service when it is not needed.
