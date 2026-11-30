# SkillBridge Full Stack Career Portal

SkillBridge is a deployed career portal for students, recruiters and administrators. It provides verified registration, job and internship discovery, saved opportunities, application tracking, recruiter workflows, administrator controls, password recovery and real Gmail notifications.

## Live application

https://skillbridge.gt.tc

## Demo login accounts

These accounts contain demonstration data and are intended for project evaluation only.

| Role | Email | Password |
| --- | --- | --- |
| Student | `student@skillbridge.demo` | `Demo@123` |
| Recruiter | `recruiter@skillbridge.demo` | `Demo@123` |
| Administrator | `admin@skillbridge.demo` | `Demo@123` |

## Simple project structure

The `Coding` directory contains exactly three technical areas:

```text
Coding/
  Frontend/   React and TypeScript user interface
  Backend/    PHP REST API and PHPMailer email service
  Database/   MySQL schema
```

Read `PROJECT_STRUCTURE.md` before presenting the code. The full report and video presentation script are in `Documentation`.

## Main technology

- Frontend: React, TypeScript, Vite, Tailwind CSS and Lucide icons
- Backend: PHP 8, PDO, REST-style JSON endpoints and PHPMailer
- Database: MySQL
- Authentication: password hashing, signed HTTP-only sessions and email verification codes
- Email: Gmail SMTP using a Google App Password
- Hosting: InfinityFree

## Run the frontend locally

```bash
cd Coding/Frontend
pnpm install
pnpm run dev
```

The deployed website uses the PHP API. For a full local backend setup, copy `Coding/Backend/config.example.php` to `config.php`, enter local MySQL and Gmail SMTP values, and serve the three coding directories through a PHP web server with the API path configured.

Never commit `config.php`, Gmail App Passwords or database passwords.

