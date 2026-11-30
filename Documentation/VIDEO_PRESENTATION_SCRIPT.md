# SkillBridge Project Demonstration Script

Target duration: 6 to 8 minutes. The opening introduction must be recorded in English. The remaining walkthrough can be delivered in English, Hindi or Gujarati.

## 0:00 to 0:45 Introduction in English

Hello, my name is Hensi Goriya. I am pursuing [Course and Branch] at Marwadi University, and I am currently in [Year of Study]. I completed my internship with LaunchED in the Full Stack Development domain. In this video, I will demonstrate my capstone project, SkillBridge Full Stack Career Portal. SkillBridge helps students discover jobs and internships, track applications and maintain their career profile while giving recruiters and administrators separate working dashboards.

## 0:45 to 1:20 Problem and solution

Students often search on several websites and then track applications manually. Recruiters need a structured way to publish openings and review candidates. SkillBridge combines opportunity discovery, saving, applying, application tracking, recruiter management and administrator moderation in one responsive web application.

## 1:20 to 2:00 Technology and architecture

The frontend uses React, TypeScript, Vite, Tailwind CSS and Lucide icons. The backend is a PHP REST API that uses PDO and PHPMailer. MySQL stores users, opportunities, applications, saved opportunities, verification codes and contact messages. Gmail SMTP sends real verification, password reset and contact emails. The deployed application is hosted on InfinityFree.

Show the `Coding` folder and explain that it contains only `Frontend`, `Backend` and `Database`.

## 2:00 to 2:50 Public website

Open https://skillbridge.gt.tc. Show the home page, navigation, Jobs, Internships, About and Contact pages. Explain the responsive design and dark mode. Open one opportunity and demonstrate search and filters.

## 2:50 to 3:50 Student demonstration

Log in with `student@skillbridge.demo` and password `Demo@123`. Show the dashboard, saved opportunities, applications and profile. Explain that a student can upload a resume, apply only once to an opportunity and see each application status.

## 3:50 to 4:50 Recruiter demonstration

Sign out and log in with `recruiter@skillbridge.demo` and password `Demo@123`. Show listing creation, listing management and candidate review. Open an application and explain how the recruiter changes its status. Mention that backend ownership checks prevent a recruiter from editing another recruiter's listings.

## 4:50 to 5:35 Administrator demonstration

Sign out and log in with `admin@skillbridge.demo` and password `Demo@123`. Show system statistics, user controls, opportunity moderation and recruiter approval. Explain that administrator access is protected and cannot be created through public registration.

## 5:35 to 6:20 Gmail and security

Open Registration and explain that SkillBridge sends a six-digit verification code through real Gmail SMTP. The latest code remains valid for 60 minutes. Also mention password reset emails, hashed passwords, signed HTTP-only sessions, server-side role checks and rate limits.

Do not display the Gmail App Password, database password or hosting password in the video.

## 6:20 to 7:00 Challenges and solutions

The main challenges were deploying a full-stack project on free hosting, delivering Gmail messages reliably and preventing unauthorized role actions. I solved these by using a PHP and MySQL deployment compatible with InfinityFree, PHPMailer with a Google App Password, database constraints, server-side authorization and a 60-minute verification flow based on the database clock.

## 7:00 to 7:20 Closing

SkillBridge gave me practical experience in frontend development, REST APIs, databases, authentication, email integration, deployment, testing and technical documentation. Thank you for watching my SkillBridge capstone project demonstration.

## Recording checklist

- Record in a quiet room with clear voice and clean screen sharing.
- Keep the video between 5 and 10 minutes.
- Export the final video as MP4.
- Upload the MP4 to Google Drive and enable Anyone with the link can view.
- Do not expose any private passwords or configuration files.

