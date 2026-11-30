export type Role = "STUDENT" | "RECRUITER" | "ADMIN";

export interface User {
  id: string;
  name: string;
  email: string;
  role: Role;
  status?: "ACTIVE" | "INACTIVE";
  phone?: string;
  college?: string;
  degree?: string;
  graduationYear?: string;
  skills?: string[];
  interests?: string;
  bio?: string;
  company?: string;
  emailVerified?: boolean;
  recruiterApproved?: boolean;
  resumeName?: string;
}

export interface Opportunity {
  id: string;
  recruiterId: string;
  kind: "JOB" | "INTERNSHIP";
  title: string;
  company: string;
  location: string;
  workMode: string;
  jobType: string;
  experienceLevel: string;
  salary?: string;
  duration?: string;
  stipend?: string;
  description: string;
  responsibilities: string;
  requirements: string;
  skills: string[];
  deadline: string;
  status: "ACTIVE" | "INACTIVE";
  featured: boolean;
  applicantCount: number;
  isSaved?: boolean;
  hasApplied?: boolean;
  createdAt: string;
}

export type PublicPage = "home" | "jobs" | "internships" | "about" | "contact" | "login" | "register" | "verify-email" | "forgot-password" | "reset-password" | "terms" | "privacy";
