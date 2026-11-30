# SkillBridge Project Structure

Use this file as the order for explaining the project to faculty.

## Coding Frontend

- `index.html` creates the browser root element.
- `main.tsx` starts React and loads the application.
- `app/SkillBridgeApp.tsx` controls public pages, authentication screens, routing and the signed-in dashboard.
- `app/globals.css` contains the complete responsive design, light theme and dark theme.
- `components/skillbridge/Landing.tsx` contains Home, About and Contact page content.
- `components/skillbridge/AuthPanel.tsx` contains Login and Registration forms.
- `components/skillbridge/AccountAccess.tsx` contains email verification, forgot-password and reset-password forms.
- `components/skillbridge/OpportunityBrowser.tsx` contains job and internship search, filters and detail views.
- `components/skillbridge/Dashboard.tsx` contains Student, Recruiter and Administrator dashboards.
- `components/skillbridge/api.ts` is the single frontend helper for calling the PHP REST API.
- `components/skillbridge/types.ts` defines the TypeScript data models shared by the frontend.
- `components/skillbridge/Brand.tsx` renders the SkillBridge brand mark.
- `vite.config.ts`, `tsconfig.json` and `package.json` define the frontend build.

## Coding Backend

- `api.php` is the complete REST API. It handles authentication, sessions, opportunities, applications, profiles, contact messages, dashboards and email workflows.
- `config.example.php` documents required database and Gmail SMTP settings without containing real secrets.
- `vendor/phpmailer` contains the PHPMailer library used for Gmail SMTP delivery.
- A real deployment creates `config.php` from the example. That file is intentionally excluded from GitHub and the ZIP.

## Coding Database

- `schema.sql` creates users, opportunities, applications, saved opportunities, verification codes, rate limits and contact messages.
- Unique indexes prevent duplicate applications and saved jobs.
- Foreign keys connect users, opportunities and applications.

## Request flow

1. A user performs an action in the React interface.
2. `api.ts` sends a JSON request to `/api/skillbridge/...`.
3. `api.php` validates the request, session and role.
4. PDO reads or updates MySQL.
5. PHPMailer sends Gmail notifications when required.
6. The API returns JSON and React updates the interface.

## Presentation order

1. Open `README.md` and show the live URL and demo accounts.
2. Open `Coding/Frontend/app/SkillBridgeApp.tsx`.
3. Open `Coding/Frontend/components/skillbridge/api.ts`.
4. Open `Coding/Backend/api.php`.
5. Open `Coding/Database/schema.sql`.
6. Demonstrate Student, Recruiter and Administrator logins on the live website.

