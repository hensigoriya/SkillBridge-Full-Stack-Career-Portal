# PHPMailer deployment dependency

This directory contains the minimal runtime files from PHPMailer 7.2.0:

- `Exception.php`
- `PHPMailer.php`
- `SMTP.php`
- `LICENSE`

SkillBridge uses this library for authenticated Gmail SMTP on the InfinityFree PHP deployment. The source is copied to `infinityfree/dist/vendor/phpmailer/` by `pnpm run build:infinityfree`.

Official project: https://github.com/PHPMailer/PHPMailer

