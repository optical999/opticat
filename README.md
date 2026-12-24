# OptiCAT

Shop app for opticians (made for Optical Axis, Rawalpindi). Live at https://app.opticalaxis.pk

- `app/index.html` — the app (the version that runs inside Claude for trying changes)
- `server/index.html` — the same app built for the live site (Firebase). Upload this to cPanel.
- `server/pwa/` — install files for tablets (manifest, service worker, icons). Upload next to index.html.
- `server/firestore.rules` — paste into Firebase → Firestore → Rules → Publish.
- `build/` — what turns `app/index.html` into `server/index.html`.
- `wordpress/oax-card/` — the loyalty card plugin for opticalaxis.pk.

Customer data is not here: it lives in Firebase.
