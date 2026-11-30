<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(503);
    echo json_encode(['error' => 'Server configuration is not installed.']);
    exit;
}
$config = require $configPath;

session_name('skillbridge_session');
session_set_cookie_params([
    'lifetime' => 604800,
    'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function respond(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function uuid4(): string {
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function body(): array {
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function valid_password(string $password): bool {
    return strlen($password) >= 8 && preg_match('/[a-z]/', $password) && preg_match('/[A-Z]/', $password) && preg_match('/\d/', $password);
}

function csv_skills(mixed $value): string {
    return is_array($value) ? implode(', ', array_map('trim', $value)) : trim((string) $value);
}

function public_user(array $row): array {
    return [
        'id' => $row['id'], 'name' => $row['name'], 'email' => $row['email'], 'role' => $row['role'], 'status' => $row['status'],
        'phone' => $row['phone'], 'college' => $row['college'], 'degree' => $row['degree'], 'graduationYear' => $row['graduation_year'],
        'skills' => array_values(array_filter(array_map('trim', explode(',', (string) $row['skills'])))),
        'interests' => $row['interests'], 'bio' => $row['bio'], 'company' => $row['company'], 'resumeName' => $row['resume_name'],
        'emailVerified' => (bool) $row['email_verified'], 'recruiterApproved' => (bool) $row['recruiter_approved'],
    ];
}

function map_opportunity(array $row): array {
    return [
        'id' => $row['id'], 'recruiterId' => $row['recruiter_id'], 'kind' => $row['kind'], 'title' => $row['title'],
        'company' => $row['company'], 'location' => $row['location'], 'workMode' => $row['work_mode'], 'jobType' => $row['job_type'],
        'experienceLevel' => $row['experience_level'], 'salary' => $row['salary'], 'duration' => $row['duration'], 'stipend' => $row['stipend'],
        'description' => $row['description'], 'responsibilities' => $row['responsibilities'], 'requirements' => $row['requirements'],
        'skills' => array_values(array_filter(array_map('trim', explode(',', (string) $row['skills'])))),
        'deadline' => $row['deadline'], 'status' => $row['status'], 'featured' => (bool) $row['featured'],
        'createdAt' => $row['created_at'], 'applicantCount' => (int) ($row['applicant_count'] ?? 0),
        'isSaved' => (bool) ($row['is_saved'] ?? false), 'hasApplied' => (bool) ($row['has_applied'] ?? false),
    ];
}

try {
    $pdo = new PDO(
        'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
        $config['db_user'],
        $config['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false],
    );
} catch (Throwable $error) {
    error_log('SkillBridge database connection failed: ' . $error->getMessage());
    respond(['error' => 'Database connection failed.'], 503);
}

function query_one(PDO $pdo, string $sql, array $values = []): ?array {
    $statement = $pdo->prepare($sql); $statement->execute($values);
    $row = $statement->fetch(); return $row === false ? null : $row;
}

function query_all(PDO $pdo, string $sql, array $values = []): array {
    $statement = $pdo->prepare($sql); $statement->execute($values); return $statement->fetchAll();
}

function run_sql(PDO $pdo, string $sql, array $values = []): int {
    $statement = $pdo->prepare($sql); $statement->execute($values); return $statement->rowCount();
}

function ensure_schema(PDO $pdo): void {
    try {
        $pdo->query('SELECT 1 FROM users LIMIT 1');
        return;
    } catch (PDOException $error) {
        // MySQL error 1146 means the initial database schema has not been imported yet.
        if ((int) ($error->errorInfo[1] ?? 0) !== 1146) throw $error;
    }

    $schemaPath = dirname(__DIR__) . '/Database/schema.sql';
    $schema = is_file($schemaPath) ? file_get_contents($schemaPath) : false;
    if ($schema === false) throw new RuntimeException('Database schema file is missing.');

    foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') $pdo->exec($statement);
    }
}

function current_user(PDO $pdo): ?array {
    if (empty($_SESSION['user_id'])) return null;
    $user = query_one($pdo, 'SELECT * FROM users WHERE id=?', [$_SESSION['user_id']]);
    return $user && $user['status'] === 'ACTIVE' ? $user : null;
}

function require_role(PDO $pdo, array $roles = []): array {
    $user = current_user($pdo);
    if (!$user) respond(['error' => 'Please sign in to continue.'], 401);
    if ($roles && !in_array($user['role'], $roles, true)) respond(['error' => 'You do not have permission to perform this action.'], 403);
    return $user;
}

function rate_limited(PDO $pdo, string $action, int $limit, int $windowSeconds): bool {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $key = $action . ':' . $ip;
    $record = query_one($pdo, 'SELECT window_start,request_count FROM rate_limits WHERE rate_key=?', [$key]);
    if (!$record || time() - strtotime($record['window_start']) >= $windowSeconds) {
        run_sql($pdo, 'INSERT INTO rate_limits (rate_key,window_start,request_count) VALUES (?,NOW(),1) ON DUPLICATE KEY UPDATE window_start=NOW(),request_count=1', [$key]);
        return false;
    }
    if ((int) $record['request_count'] >= $limit) return true;
    run_sql($pdo, 'UPDATE rate_limits SET request_count=request_count+1 WHERE rate_key=?', [$key]);
    return false;
}

function issue_code(PDO $pdo, array $config, string $email, string $purpose): string {
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = hash_hmac('sha256', $purpose . ':' . $email . ':' . $code, $config['app_secret']);
    run_sql($pdo, 'INSERT INTO auth_codes (id,email,purpose,code_hash,attempts,expires_at) VALUES (?,?,?,?,0,DATE_ADD(NOW(),INTERVAL 60 MINUTE)) ON DUPLICATE KEY UPDATE id=VALUES(id),code_hash=VALUES(code_hash),attempts=0,expires_at=VALUES(expires_at),created_at=CURRENT_TIMESTAMP', [uuid4(), $email, $purpose, $hash]);
    return $code;
}

function consume_code(PDO $pdo, array $config, string $email, string $purpose, string $code): bool {
    $record = query_one($pdo, 'SELECT *,expires_at>NOW() is_valid FROM auth_codes WHERE email=? AND purpose=?', [$email, $purpose]);
    if (!$record || (int) $record['attempts'] >= 5 || !(bool) $record['is_valid']) return false;
    $hash = hash_hmac('sha256', $purpose . ':' . $email . ':' . $code, $config['app_secret']);
    if (!hash_equals($record['code_hash'], $hash)) {
        run_sql($pdo, 'UPDATE auth_codes SET attempts=attempts+1 WHERE id=?', [$record['id']]); return false;
    }
    run_sql($pdo, 'DELETE FROM auth_codes WHERE id=?', [$record['id']]); return true;
}

function send_email(array $config, string $to, string $subject, string $message, ?string $replyTo = null): string {
    if (empty($config['smtp_user']) || empty($config['smtp_pass']) || empty($config['smtp_from'])) return 'not_configured';
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return 'failed';

    $mailerRoot = __DIR__ . '/vendor/phpmailer';
    $mailerFiles = [
        $mailerRoot . '/Exception.php',
        $mailerRoot . '/PHPMailer.php',
        $mailerRoot . '/SMTP.php',
    ];
    foreach ($mailerFiles as $mailerFile) {
        if (!is_file($mailerFile)) {
            error_log('SkillBridge email failed: PHPMailer dependency is missing.');
            return 'failed';
        }
        require_once $mailerFile;
    }

    try {
        $port = (int) ($config['smtp_port'] ?? 465);
        $secure = filter_var($config['smtp_secure'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) ($config['smtp_host'] ?? 'smtp.gmail.com');
        $mail->Port = $port;
        $mail->SMTPAuth = true;
        $mail->AuthType = 'LOGIN';
        $mail->Username = (string) $config['smtp_user'];
        $mail->Password = (string) $config['smtp_pass'];
        $mail->Timeout = 20;
        $mail->CharSet = 'UTF-8';
        $mail->SMTPDebug = !empty($config['smtp_debug']) ? \PHPMailer\PHPMailer\SMTP::DEBUG_SERVER : \PHPMailer\PHPMailer\SMTP::DEBUG_OFF;
        $mail->Debugoutput = static function (string $line, int $level): void {
            error_log('SkillBridge SMTP debug ' . $level . ': ' . trim($line));
        };
        if ($secure) {
            $mail->SMTPSecure = $port === 465
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPAutoTLS = false;
            $mail->SMTPSecure = '';
        }
        $mail->setFrom((string) $config['smtp_from'], 'SkillBridge');
        $mail->addAddress($to);
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $mail->addReplyTo($replyTo);
        $mail->Subject = str_replace(["\r", "\n"], ' ', $subject);
        $mail->Body = $message;
        $mail->send();
        return 'sent';
    } catch (Throwable $error) {
        error_log('SkillBridge PHPMailer delivery failed: ' . $error->getMessage());
        return 'failed';
    }
}

function verification_email_message(string $name, string $email, string $code, bool $resent = false): string {
    $label = $resent ? 'new verification code' : 'verification code';
    $verifyUrl = 'https://skillbridge.gt.tc/verify-email?email=' . rawurlencode($email) . '&code=' . rawurlencode($code);
    return "Hello {$name},\n\nYour SkillBridge {$label} is {$code}. It expires in 60 minutes.\n\nOpen this link to pre-fill the verification form:\n{$verifyUrl}\n\nUse the newest email if you requested another code, because a new code replaces the previous one.\n\nIf you did not create this account, you can ignore this email.\n\nSkillBridge Team";
}

function seed_if_empty(PDO $pdo): void {
    $count = query_one($pdo, 'SELECT COUNT(*) AS total FROM users');
    if ((int) ($count['total'] ?? 0) > 0) return;
    $hash = password_hash('Demo@123', PASSWORD_DEFAULT);
    $users = [
        ['demo-student','Aarav Sharma','student@skillbridge.demo','STUDENT','',1,0],
        ['demo-recruiter','Meera Iyer','recruiter@skillbridge.demo','RECRUITER','NexaLabs',1,1],
        ['demo-admin','SkillBridge Admin','admin@skillbridge.demo','ADMIN','',1,0],
    ];
    foreach ($users as $u) run_sql($pdo, 'INSERT INTO users (id,name,email,password_hash,role,company,email_verified,recruiter_approved,skills,interests,bio) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$u[0],$u[1],$u[2],$hash,$u[3],$u[4],$u[5],$u[6],$u[3]==='STUDENT'?'React, TypeScript, Node.js, SQL':'Hiring, Talent operations','Career development','SkillBridge demonstration account.']);
    $opportunities = [
        ['opp-frontend','JOB','Junior Frontend Developer','NexaLabs','Bengaluru, India','Hybrid','Full-time','Entry level','₹5–7 LPA','','','Build polished, accessible interfaces for a fast-growing learning platform.','Create reusable components; collaborate with design and APIs.','Strong HTML, CSS and JavaScript fundamentals.','React, TypeScript, Tailwind CSS','2027-06-30',1],
        ['opp-backend','JOB','Associate Backend Engineer','CloudCraft Systems','Pune, India','Remote','Full-time','Entry level','₹6–9 LPA','','','Design reliable APIs and data services used by thousands of learners.','Develop REST APIs; write tests; monitor service health.','Node.js fundamentals and knowledge of databases.','Node.js, Express, MySQL, REST APIs','2027-07-15',1],
        ['opp-data','JOB','Graduate Data Analyst','InsightForge','Hyderabad, India','On-site','Full-time','Fresher','₹4–6 LPA','','','Turn product and customer data into practical business insights.','Build dashboards; validate datasets; present findings.','Comfort with spreadsheets and basic SQL.','SQL, Python, Power BI','2027-07-08',0],
        ['opp-ui-intern','INTERNSHIP','UI/UX Design Intern','PixelSpring Studio','Mumbai, India','Hybrid','Internship','Student','','3 months','₹18,000/month','Work with product designers to research and prototype mobile experiences.','Create wireframes; run usability checks; maintain design systems.','Portfolio showing interface and visual design work.','Figma, Prototyping, User Research','2027-05-31',1],
        ['opp-web-intern','INTERNSHIP','Web Development Intern','NexaLabs','Remote','Remote','Internship','Student','','6 months','₹22,000/month','Ship production web features with a supportive engineering team.','Implement pages; integrate APIs; participate in code review.','Two web projects and strong learning mindset.','JavaScript, React, Git','2027-06-20',1],
        ['opp-marketing-intern','INTERNSHIP','Product Marketing Intern','LaunchLane','Delhi, India','Hybrid','Internship','Student','','4 months','₹15,000/month','Help communicate new product features to students and educators.','Draft campaigns; interview users; report campaign results.','Clear writing and analytical thinking.','Content, Analytics, Communication','2027-06-10',0],
    ];
    foreach ($opportunities as $o) run_sql($pdo, 'INSERT INTO opportunities (id,recruiter_id,kind,title,company,location,work_mode,job_type,experience_level,salary,duration,stipend,description,responsibilities,requirements,skills,deadline,status,featured) VALUES (?,\'demo-recruiter\',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,\'ACTIVE\',?)', $o);
}

try {
    ensure_schema($pdo);
    seed_if_empty($pdo);
    $path = trim((string) ($_GET['path'] ?? ''), '/');
    $parts = $path === '' ? [] : explode('/', $path);
    [$section, $id, $action] = array_pad($parts, 3, null);
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $auth = current_user($pdo);

    if ($section === 'health' && $method === 'GET') respond(['status' => 'ok', 'service' => 'SkillBridge PHP API', 'database' => 'connected']);

    if ($section === 'auth' && $id === 'register' && $method === 'POST') {
        if (rate_limited($pdo, 'register', 5, 3600)) respond(['error' => 'Too many registration attempts. Please try again later.'], 429);
        $data = body(); $name = trim((string) ($data['name'] ?? '')); $email = strtolower(trim((string) ($data['email'] ?? ''))); $password = (string) ($data['password'] ?? ''); $role = ($data['role'] ?? '') === 'RECRUITER' ? 'RECRUITER' : 'STUDENT';
        if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !valid_password($password)) respond(['error' => 'Enter a valid name, email, and password with 8+ characters, uppercase, lowercase, and a number.'], 400);
        $company = $role === 'RECRUITER' ? trim((string) ($data['company'] ?? '')) : '';
        if ($role === 'RECRUITER' && strlen($company) < 2) respond(['error' => 'Recruiter accounts require a company name.'], 400);
        $existing = query_one($pdo, 'SELECT name,email_verified FROM users WHERE email=?', [$email]);
        if ($existing) {
            if ($existing['email_verified']) respond(['error' => 'An account with this email already exists. Sign in or reset your password.'], 409);
            $code = issue_code($pdo, $config, $email, 'VERIFY_EMAIL');
            $delivery = send_email($config, $email, 'Verify your SkillBridge email', verification_email_message($existing['name'], $email, $code, true));
            respond(['message' => $delivery === 'sent' ? 'This account already exists but is not verified. A new verification code was sent.' : 'This account exists but email delivery failed.', 'requiresVerification' => true, 'email' => $email, 'emailDelivery' => $delivery]);
        }
        run_sql($pdo, 'INSERT INTO users (id,name,email,password_hash,role,company,email_verified,recruiter_approved,skills,interests,bio) VALUES (?,?,?,?,?,?,0,?,?,?,?)', [uuid4(),$name,$email,password_hash($password,PASSWORD_DEFAULT),$role,$company,$role==='STUDENT'?1:0,'','','']);
        $code = issue_code($pdo, $config, $email, 'VERIFY_EMAIL');
        $delivery = send_email($config, $email, 'Verify your SkillBridge email', verification_email_message($name, $email, $code));
        respond(['message' => $delivery === 'sent' ? 'Account created. Check your email for the verification code.' : 'Account created, but email delivery failed.', 'requiresVerification' => true, 'email' => $email, 'emailDelivery' => $delivery], 201);
    }

    if ($section === 'auth' && $id === 'verify-email' && $method === 'POST') {
        $data = body(); $email = strtolower(trim((string) ($data['email'] ?? ''))); $code = trim((string) ($data['code'] ?? ''));
        if (!preg_match('/^\d{6}$/', $code) || !consume_code($pdo, $config, $email, 'VERIFY_EMAIL', $code)) respond(['error' => 'The verification code is invalid or expired.'], 400);
        run_sql($pdo, 'UPDATE users SET email_verified=1 WHERE email=?', [$email]);
        $user = query_one($pdo, 'SELECT * FROM users WHERE email=?', [$email]); if (!$user) respond(['error' => 'Account not found.'], 404);
        $_SESSION['user_id'] = $user['id']; session_regenerate_id(true);
        $delivery = send_email($config, $email, 'Welcome to SkillBridge', "Hello {$user['name']},\n\nYour SkillBridge account is ready.\n\nSkillBridge Team");
        respond(['message' => $user['role'] === 'RECRUITER' ? 'Email verified. Your recruiter account is awaiting administrator approval.' : 'Email verified. Welcome to SkillBridge.', 'user' => public_user($user), 'emailDelivery' => $delivery]);
    }

    if ($section === 'auth' && $id === 'resend-verification' && $method === 'POST') {
        $data = body(); $email = strtolower(trim((string) ($data['email'] ?? ''))); $user = query_one($pdo, 'SELECT name,email_verified FROM users WHERE email=?', [$email]);
        if (!$user || $user['email_verified']) respond(['message' => 'If the account needs verification, a new code has been prepared.']);
        $code = issue_code($pdo, $config, $email, 'VERIFY_EMAIL'); $delivery = send_email($config, $email, 'Verify your SkillBridge email', verification_email_message($user['name'], $email, $code, true));
        respond(['message' => $delivery === 'sent' ? 'A new verification code was sent.' : 'Email delivery failed.', 'emailDelivery' => $delivery]);
    }

    if ($section === 'auth' && $id === 'login' && $method === 'POST') {
        $data = body(); $email = strtolower(trim((string) ($data['email'] ?? ''))); $user = query_one($pdo, 'SELECT * FROM users WHERE email=?', [$email]);
        if (!$user || !password_verify((string) ($data['password'] ?? ''), $user['password_hash'])) respond(['error' => 'Invalid email or password.'], 401);
        if ($user['status'] !== 'ACTIVE') respond(['error' => 'This account is inactive. Contact an administrator.'], 403);
        if (!$user['email_verified']) respond(['error' => 'Verify your email before signing in.', 'requiresVerification' => true, 'email' => $email], 403);
        session_regenerate_id(true); $_SESSION['user_id'] = $user['id']; respond(['message' => 'Welcome back.', 'user' => public_user($user)]);
    }

    if ($section === 'auth' && $id === 'forgot-password' && $method === 'POST') {
        if (rate_limited($pdo, 'forgot-password', 5, 3600)) respond(['error' => 'Too many reset requests. Please try again later.'], 429);
        $data = body(); $email = strtolower(trim((string) ($data['email'] ?? ''))); $user = query_one($pdo, 'SELECT name FROM users WHERE email=?', [$email]);
        if (!$user) respond(['message' => 'If an account exists, a password-reset code has been prepared.']);
        $code = issue_code($pdo, $config, $email, 'RESET_PASSWORD'); $delivery = send_email($config, $email, 'Reset your SkillBridge password', "Hello {$user['name']},\n\nYour SkillBridge password-reset code is {$code}. It expires in 60 minutes.\n\nUse the newest email if you requested another code, because a new code replaces the previous one.\n\nSkillBridge Team");
        respond(['message' => $delivery === 'sent' ? 'Check your email for the password-reset code.' : 'Email delivery failed.', 'emailDelivery' => $delivery]);
    }

    if ($section === 'auth' && $id === 'reset-password' && $method === 'POST') {
        $data = body(); $email = strtolower(trim((string) ($data['email'] ?? ''))); $code = trim((string) ($data['code'] ?? '')); $password = (string) ($data['password'] ?? '');
        if (!valid_password($password)) respond(['error' => 'Use at least 8 characters with uppercase, lowercase and a number.'], 400);
        if (!preg_match('/^\d{6}$/', $code) || !consume_code($pdo, $config, $email, 'RESET_PASSWORD', $code)) respond(['error' => 'The reset code is invalid or expired.'], 400);
        $changed = run_sql($pdo, 'UPDATE users SET password_hash=?,email_verified=1 WHERE email=?', [password_hash($password,PASSWORD_DEFAULT),$email]);
        respond($changed ? ['message' => 'Password updated and email verified. You can now sign in.'] : ['error' => 'Account not found.'], $changed ? 200 : 404);
    }

    if ($section === 'auth' && $id === 'logout' && $method === 'POST') { $_SESSION = []; session_destroy(); respond(['message' => 'Signed out.']); }
    if ($section === 'auth' && $id === 'me' && $method === 'GET') respond(['user' => $auth ? public_user($auth) : null]);

    if ($section === 'account' && $id === 'password' && $method === 'POST') {
        $user = require_role($pdo); $data = body(); $new = (string) ($data['newPassword'] ?? '');
        if (!valid_password($new)) respond(['error' => 'Use at least 8 characters with uppercase, lowercase and a number.'], 400);
        if (!password_verify((string) ($data['currentPassword'] ?? ''), $user['password_hash'])) respond(['error' => 'Current password is incorrect.'], 400);
        run_sql($pdo, 'UPDATE users SET password_hash=? WHERE id=?', [password_hash($new,PASSWORD_DEFAULT),$user['id']]); respond(['message' => 'Password changed successfully.']);
    }
    if ($section === 'account' && $method === 'DELETE') {
        $user = require_role($pdo); if ($user['role'] === 'ADMIN') respond(['error' => 'Administrator accounts cannot be self-deleted.'], 400); $data = body();
        if (!password_verify((string) ($data['password'] ?? ''), $user['password_hash'])) respond(['error' => 'Password confirmation is incorrect.'], 400);
        if ($user['resume_key']) @unlink(__DIR__ . '/private_resumes/' . basename($user['resume_key']));
        run_sql($pdo, 'DELETE FROM users WHERE id=?', [$user['id']]); $_SESSION=[]; session_destroy(); respond(['message' => 'Account deleted.']);
    }

    if ($section === 'stats' && $id === 'public' && $method === 'GET') {
        $stats = query_one($pdo, "SELECT (SELECT COUNT(*) FROM opportunities WHERE status='ACTIVE') openings,(SELECT COUNT(*) FROM opportunities WHERE status='ACTIVE' AND kind='JOB') jobs,(SELECT COUNT(*) FROM opportunities WHERE status='ACTIVE' AND kind='INTERNSHIP') internships"); respond(['stats'=>$stats]);
    }

    if ($section === 'opportunities' && $method === 'GET') {
        if ($id) {
            $row = query_one($pdo, 'SELECT o.*,(SELECT COUNT(*) FROM applications a WHERE a.opportunity_id=o.id) applicant_count FROM opportunities o WHERE o.id=?', [$id]);
            if (!$row) respond(['error'=>'Opportunity not found.'],404);
            if ($auth && $auth['role']==='STUDENT') { $row['is_saved']=(bool)query_one($pdo,'SELECT 1 FROM saved_opportunities WHERE student_id=? AND opportunity_id=?',[$auth['id'],$id]); $row['has_applied']=(bool)query_one($pdo,'SELECT 1 FROM applications WHERE student_id=? AND opportunity_id=?',[$auth['id'],$id]); }
            respond(['opportunity'=>map_opportunity($row)]);
        }
        $clauses=["o.status='ACTIVE'"]; $values=[]; $kind=(string)($_GET['kind']??''); $search=trim((string)($_GET['search']??'')); $location=trim((string)($_GET['location']??'')); $workMode=trim((string)($_GET['workMode']??''));
        if (in_array($kind,['JOB','INTERNSHIP'],true)) {$clauses[]='o.kind=?';$values[]=$kind;} if($search!==''){$clauses[]='(o.title LIKE ? OR o.company LIKE ? OR o.skills LIKE ?)';$term="%{$search}%";$values=array_merge($values,[$term,$term,$term]);} if($location!==''){$clauses[]='o.location LIKE ?';$values[]="%{$location}%";} if($workMode!==''){$clauses[]='o.work_mode=?';$values[]=$workMode;}
        $where=implode(' AND ',$clauses); $page=max(1,(int)($_GET['page']??1)); $limit=6; $offset=($page-1)*$limit; $total=(int)(query_one($pdo,"SELECT COUNT(*) total FROM opportunities o WHERE {$where}",$values)['total']??0);
        $rows=query_all($pdo,"SELECT o.*,(SELECT COUNT(*) FROM applications a WHERE a.opportunity_id=o.id) applicant_count FROM opportunities o WHERE {$where} ORDER BY o.featured DESC,o.created_at DESC LIMIT {$limit} OFFSET {$offset}",$values);
        if($auth&&$auth['role']==='STUDENT')foreach($rows as &$row){$row['is_saved']=(bool)query_one($pdo,'SELECT 1 FROM saved_opportunities WHERE student_id=? AND opportunity_id=?',[$auth['id'],$row['id']]);$row['has_applied']=(bool)query_one($pdo,'SELECT 1 FROM applications WHERE student_id=? AND opportunity_id=?',[$auth['id'],$row['id']]);} unset($row);
        respond(['items'=>array_map('map_opportunity',$rows),'page'=>$page,'pages'=>max(1,(int)ceil($total/$limit)),'total'=>$total]);
    }

    if ($section === 'saved') {
        $user=require_role($pdo,['STUDENT']);
        if($method==='GET'){$rows=query_all($pdo,'SELECT o.*,1 is_saved,EXISTS(SELECT 1 FROM applications a WHERE a.opportunity_id=o.id AND a.student_id=?) has_applied,(SELECT COUNT(*) FROM applications x WHERE x.opportunity_id=o.id) applicant_count FROM saved_opportunities s JOIN opportunities o ON o.id=s.opportunity_id WHERE s.student_id=? ORDER BY s.created_at DESC',[$user['id'],$user['id']]);respond(['items'=>array_map('map_opportunity',$rows)]);}
        if($method==='POST'){$data=body();$opp=(string)($data['opportunityId']??'');if(!query_one($pdo,"SELECT 1 FROM opportunities WHERE id=? AND status='ACTIVE' AND deadline>=CURDATE()",[$opp]))respond(['error'=>'This opportunity is no longer available.'],400);run_sql($pdo,'INSERT IGNORE INTO saved_opportunities (id,student_id,opportunity_id) VALUES (?,?,?)',[uuid4(),$user['id'],$opp]);respond(['message'=>'Opportunity saved.'],201);}
        if($method==='DELETE'&&$id){run_sql($pdo,'DELETE FROM saved_opportunities WHERE student_id=? AND opportunity_id=?',[$user['id'],$id]);respond(['message'=>'Removed from saved opportunities.']);}
    }

    if ($section === 'applications') {
        if($method==='POST'){$user=require_role($pdo,['STUDENT']);$data=body();$opp=(string)($data['opportunityId']??'');if(!query_one($pdo,"SELECT 1 FROM opportunities WHERE id=? AND status='ACTIVE' AND deadline>=CURDATE()",[$opp]))respond(['error'=>'This opportunity is inactive, expired or unavailable.'],400);try{run_sql($pdo,'INSERT INTO applications (id,student_id,opportunity_id,cover_letter) VALUES (?,?,?,?)',[uuid4(),$user['id'],$opp,trim((string)($data['coverLetter']??''))]);respond(['message'=>'Application submitted successfully.'],201);}catch(PDOException){respond(['error'=>'You have already applied to this opportunity.'],409);}}
        if($method==='GET'){$user=require_role($pdo,['STUDENT']);respond(['items'=>query_all($pdo,'SELECT a.id,a.status,a.applied_at,a.updated_at,o.id opportunity_id,o.title,o.company,o.kind,o.location FROM applications a JOIN opportunities o ON o.id=a.opportunity_id WHERE a.student_id=? ORDER BY a.applied_at DESC',[$user['id']])]);}
        if($method==='PATCH'&&$id&&$action==='status'){$user=require_role($pdo,['RECRUITER','ADMIN']);$data=body();$status=(string)($data['status']??'');if(!in_array($status,['UNDER_REVIEW','SHORTLISTED','ACCEPTED','REJECTED'],true))respond(['error'=>'Invalid application status.'],400);$sql='UPDATE applications SET status=? WHERE id=?';$vals=[$status,$id];if($user['role']==='RECRUITER'){$sql.=' AND EXISTS(SELECT 1 FROM opportunities o WHERE o.id=applications.opportunity_id AND o.recruiter_id=?)';$vals[]=$user['id'];}if(!run_sql($pdo,$sql,$vals))respond(['error'=>'Application not found or access denied.'],404);$details=query_one($pdo,'SELECT u.name,u.email,o.title,o.company FROM applications a JOIN users u ON u.id=a.student_id JOIN opportunities o ON o.id=a.opportunity_id WHERE a.id=?',[$id]);$delivery=$details?send_email($config,$details['email'],'Application update: '.$details['title'],"Hello {$details['name']},\n\nYour application for {$details['title']} at {$details['company']} is now " . strtolower(str_replace('_',' ',$status)) . ".\n\nSkillBridge Team"):'failed';respond(['message'=>'Application status updated.','emailDelivery'=>$delivery]);}
    }

    if ($section === 'profile') {
        $user=require_role($pdo); if($method==='GET')respond(['user'=>public_user($user)]);
        if($method==='PUT'){$data=body();run_sql($pdo,'UPDATE users SET name=?,phone=?,college=?,degree=?,graduation_year=?,skills=?,interests=?,bio=?,company=? WHERE id=?',[trim((string)($data['name']??'')),trim((string)($data['phone']??'')),trim((string)($data['college']??'')),trim((string)($data['degree']??'')),trim((string)($data['graduationYear']??'')),csv_skills($data['skills']??''),trim((string)($data['interests']??'')),trim((string)($data['bio']??'')),trim((string)($data['company']??'')),$user['id']]);$updated=query_one($pdo,'SELECT * FROM users WHERE id=?',[$user['id']]);respond(['message'=>'Profile updated.','user'=>public_user($updated)]);}
    }

    if ($section === 'resume') {
        $user=require_role($pdo);
        if($method==='POST'){if($user['role']!=='STUDENT')respond(['error'=>'Only student accounts can upload resumes.'],403);$file=$_FILES['resume']??null;if(!$file||$file['error']!==UPLOAD_ERR_OK)respond(['error'=>'Choose a resume file.'],400);$allowed=['application/pdf','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document'];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);if(!in_array($mime,$allowed,true)||$file['size']>2097152)respond(['error'=>'Upload a PDF, DOC, or DOCX file up to 2 MB.'],400);$key=uuid4();$target=__DIR__.'/private_resumes/'.$key;if(!move_uploaded_file($file['tmp_name'],$target))respond(['error'=>'Resume upload failed.'],500);if($user['resume_key'])@unlink(__DIR__.'/private_resumes/'.basename($user['resume_key']));run_sql($pdo,'UPDATE users SET resume_key=?,resume_name=? WHERE id=?',[$key,basename($file['name']),$user['id']]);respond(['message'=>'Resume uploaded securely.','resumeName'=>basename($file['name'])]);}
        if($method==='GET'){$targetId=$id?:$user['id'];if($targetId!==$user['id']&&$user['role']==='RECRUITER'&&!query_one($pdo,'SELECT 1 FROM applications a JOIN opportunities o ON o.id=a.opportunity_id WHERE a.student_id=? AND o.recruiter_id=? LIMIT 1',[$targetId,$user['id']]))respond(['error'=>'Resume access denied.'],403);if($targetId!==$user['id']&&!in_array($user['role'],['RECRUITER','ADMIN'],true))respond(['error'=>'Resume access denied.'],403);$owner=query_one($pdo,'SELECT resume_key,resume_name FROM users WHERE id=?',[$targetId]);$file=$owner?__DIR__.'/private_resumes/'.basename((string)$owner['resume_key']):'';if(!$owner||!$owner['resume_key']||!is_file($file))respond(['error'=>'Resume not found.'],404);header_remove('Content-Type');header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="'.str_replace('"','',(string)$owner['resume_name']).'"');readfile($file);exit;}
    }

    if ($section === 'recruiter') {
        $user=require_role($pdo,['RECRUITER']); if(!$user['recruiter_approved']&&!($id==='dashboard'&&$method==='GET'))respond(['error'=>'Your recruiter account is awaiting administrator approval.'],403);
        if($id==='opportunities'&&$method==='GET'){$rows=query_all($pdo,'SELECT o.*,(SELECT COUNT(*) FROM applications a WHERE a.opportunity_id=o.id) applicant_count FROM opportunities o WHERE o.recruiter_id=? ORDER BY o.created_at DESC',[$user['id']]);respond(['items'=>array_map('map_opportunity',$rows)]);}
        if($id==='opportunities'&&$method==='POST'){$data=body();$title=trim((string)($data['title']??''));$company=trim((string)($data['company']??$user['company']));$description=trim((string)($data['description']??''));$deadline=(string)($data['deadline']??'');if(strlen($title)<3||strlen($company)<2||strlen($description)<20||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$deadline))respond(['error'=>'Provide a valid title, company, description and deadline.'],400);$oppId=uuid4();run_sql($pdo,'INSERT INTO opportunities (id,recruiter_id,kind,title,company,location,work_mode,job_type,experience_level,salary,duration,stipend,description,responsibilities,requirements,skills,deadline,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,\'ACTIVE\')',[$oppId,$user['id'],($data['kind']??'')==='INTERNSHIP'?'INTERNSHIP':'JOB',$title,$company,(string)($data['location']??'Remote'),(string)($data['workMode']??'Hybrid'),(string)($data['jobType']??'Full-time'),(string)($data['experienceLevel']??'Entry level'),(string)($data['salary']??''),(string)($data['duration']??''),(string)($data['stipend']??''),$description,(string)($data['responsibilities']??''),(string)($data['requirements']??''),csv_skills($data['skills']??''),$deadline]);respond(['message'=>'Opportunity published.','id'=>$oppId],201);}
        if($id==='opportunities'&&$action&&$method==='PUT'){$data=body();$changed=run_sql($pdo,'UPDATE opportunities SET title=?,company=?,location=?,work_mode=?,job_type=?,experience_level=?,salary=?,duration=?,stipend=?,description=?,responsibilities=?,requirements=?,skills=?,deadline=? WHERE id=? AND recruiter_id=?',[trim((string)($data['title']??'')),trim((string)($data['company']??'')),(string)($data['location']??'Remote'),(string)($data['workMode']??'Hybrid'),(string)($data['jobType']??'Full-time'),(string)($data['experienceLevel']??'Entry level'),(string)($data['salary']??''),(string)($data['duration']??''),(string)($data['stipend']??''),trim((string)($data['description']??'')),(string)($data['responsibilities']??''),(string)($data['requirements']??''),csv_skills($data['skills']??''),(string)($data['deadline']??''),$action,$user['id']]);respond($changed?['message'=>'Opportunity updated.']:['error'=>'Listing not found or access denied.'],$changed?200:404);}
        if($id==='applications'&&$method==='GET')respond(['items'=>query_all($pdo,'SELECT a.id,a.status,a.applied_at,a.student_id,u.name student_name,u.email student_email,u.skills student_skills,u.college,u.degree,u.resume_name,o.title,o.company,o.kind,o.id opportunity_id FROM applications a JOIN opportunities o ON o.id=a.opportunity_id JOIN users u ON u.id=a.student_id WHERE o.recruiter_id=? ORDER BY a.applied_at DESC',[$user['id']])]);
        if($id==='dashboard'&&$method==='GET'){$stats=query_one($pdo,"SELECT COUNT(*) total_jobs,SUM(status='ACTIVE') active_jobs,(SELECT COUNT(*) FROM applications a JOIN opportunities x ON x.id=a.opportunity_id WHERE x.recruiter_id=?) total_applicants,(SELECT COUNT(*) FROM applications a JOIN opportunities x ON x.id=a.opportunity_id WHERE x.recruiter_id=? AND a.status IN ('APPLIED','UNDER_REVIEW')) pending_applications,(SELECT COUNT(*) FROM applications a JOIN opportunities x ON x.id=a.opportunity_id WHERE x.recruiter_id=? AND a.status='SHORTLISTED') shortlisted FROM opportunities WHERE recruiter_id=?",[$user['id'],$user['id'],$user['id'],$user['id']]);respond(['stats'=>$stats]);}
    }

    if($section==='opportunity-manage'&&$id){$user=require_role($pdo,['RECRUITER','ADMIN']);$owner=$user['role']==='RECRUITER'?' AND recruiter_id=?':'';$vals=[$id];if($owner)$vals[]=$user['id'];if($method==='PATCH'){$data=body();array_unshift($vals,($data['status']??'')==='INACTIVE'?'INACTIVE':'ACTIVE');$changed=run_sql($pdo,'UPDATE opportunities SET status=? WHERE id=?'.$owner,$vals);respond($changed?['message'=>'Listing status updated.']:['error'=>'Listing not found.'],$changed?200:404);}if($method==='DELETE'){$changed=run_sql($pdo,'DELETE FROM opportunities WHERE id=?'.$owner,$vals);respond($changed?['message'=>'Listing deleted.']:['error'=>'Listing not found.'],$changed?200:404);}}

    if($section==='dashboard'&&$id==='student'&&$method==='GET'){$user=require_role($pdo,['STUDENT']);$stats=query_one($pdo,"SELECT COUNT(*) total_applications,SUM(status IN ('APPLIED','UNDER_REVIEW')) pending_applications,SUM(status='ACCEPTED') accepted_applications,(SELECT COUNT(*) FROM saved_opportunities WHERE student_id=?) saved_opportunities FROM applications WHERE student_id=?",[$user['id'],$user['id']]);$recent=query_all($pdo,'SELECT a.id,a.status,a.applied_at,o.title,o.company,o.kind FROM applications a JOIN opportunities o ON o.id=a.opportunity_id WHERE a.student_id=? ORDER BY a.applied_at DESC LIMIT 5',[$user['id']]);respond(['stats'=>$stats,'recent'=>$recent]);}

    if($section==='admin'){$user=require_role($pdo,['ADMIN']);if($id==='dashboard'&&$method==='GET')respond(['stats'=>query_one($pdo,"SELECT (SELECT COUNT(*) FROM users WHERE role='STUDENT') total_students,(SELECT COUNT(*) FROM users WHERE role='RECRUITER') total_recruiters,(SELECT COUNT(*) FROM opportunities WHERE kind='JOB') total_jobs,(SELECT COUNT(*) FROM opportunities WHERE kind='INTERNSHIP') total_internships,(SELECT COUNT(*) FROM applications) total_applications")]);if($id==='users'&&$method==='GET')respond(['items'=>query_all($pdo,'SELECT id,name,email,role,status,company,email_verified,recruiter_approved,created_at FROM users ORDER BY created_at DESC')]);if($id==='users'&&$action&&$method==='PATCH'){if($action===$user['id'])respond(['error'=>'You cannot deactivate your own account.'],400);$data=body();run_sql($pdo,'UPDATE users SET status=? WHERE id=?',[($data['status']??'')==='INACTIVE'?'INACTIVE':'ACTIVE',$action]);respond(['message'=>'User status updated.']);}if($id==='recruiters'&&$action&&$method==='PATCH'){$data=body();$approved=($data['approved']??false)===true?1:0;$changed=run_sql($pdo,"UPDATE users SET recruiter_approved=? WHERE id=? AND role='RECRUITER'",[$approved,$action]);respond($changed?['message'=>$approved?'Recruiter approved.':'Recruiter approval removed.']:['error'=>'Recruiter not found.'],$changed?200:404);}if($id==='opportunities'&&$method==='GET'){$rows=query_all($pdo,'SELECT o.*,(SELECT COUNT(*) FROM applications a WHERE a.opportunity_id=o.id) applicant_count FROM opportunities o ORDER BY o.created_at DESC');respond(['items'=>array_map('map_opportunity',$rows)]);}if($id==='contact-messages'&&$method==='GET')respond(['items'=>query_all($pdo,'SELECT id,name,email,subject,message,created_at FROM contact_messages ORDER BY created_at DESC LIMIT 100')]);}

    if($section==='contact'&&$method==='POST'){if(rate_limited($pdo,'contact',5,3600))respond(['error'=>'Too many messages. Please try again later.'],429);$data=body();$email=trim((string)($data['email']??''));$message=trim((string)($data['message']??''));if(trim((string)($data['website']??''))!=='')respond(['message'=>'Thanks—your message has been received.'],201);if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($message)<10)respond(['error'=>'Enter a valid email and a message of at least 10 characters.'],400);$name=trim((string)($data['name']??'Visitor'));$subject=trim((string)($data['subject']??'General enquiry'));run_sql($pdo,'INSERT INTO contact_messages (id,name,email,subject,message) VALUES (?,?,?,?,?)',[uuid4(),$name,$email,$subject,$message]);$delivery=send_email($config,(string)($config['smtp_to']??$config['smtp_from']),'SkillBridge contact: '.$subject,"New contact message\n\nName: {$name}\nEmail: {$email}\nSubject: {$subject}\n\n{$message}",$email);respond(['message'=>$delivery==='sent'?'Thanks—your message was emailed to the SkillBridge team.':'Thanks—your message was stored securely. Email forwarding failed.','emailDelivery'=>$delivery],201);}

    respond(['error' => 'Endpoint not found.'], 404);
} catch (Throwable $error) {
    error_log('SkillBridge API error: ' . $error->getMessage());
    respond(['error' => 'The server could not complete this request.'], 500);
}
