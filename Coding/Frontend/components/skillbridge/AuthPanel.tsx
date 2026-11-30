"use client";

import { useState } from "react";
import { ArrowLeft, Eye, EyeOff, LockKeyhole, Mail, UserRound } from "lucide-react";
import { api } from "./api";
import { Brand } from "./Brand";
import type { PublicPage, Role, User } from "./types";

export function AuthPanel({ mode, onNavigate, onSuccess, onVerificationRequired, notify }: { mode: "login" | "register"; onNavigate: (page: PublicPage) => void; onSuccess: (user: User) => void; onVerificationRequired: (email: string, code?: string) => void; notify: (message: string, type?: "ok" | "error") => void }) {
  const [form, setForm] = useState({ name: "", email: "", password: "", confirm: "", role: "STUDENT" as Role, company: "", terms: false });
  const [show, setShow] = useState(false);
  const [busy, setBusy] = useState(false);

  const update = (key: string, value: string | boolean) => setForm((current) => ({ ...current, [key]: value }));
  async function submit(event: React.FormEvent) {
    event.preventDefault();
    if (mode === "register" && (form.password !== form.confirm || !form.terms)) return notify(form.password !== form.confirm ? "Passwords do not match." : "Accept the terms to create an account.", "error");
    setBusy(true);
    try {
      const data = await api<{ user?: User; message: string; requiresVerification?: boolean; email?: string; devVerificationCode?: string }>(`auth/${mode}`, { method: "POST", body: JSON.stringify(form) });
      notify(data.message); if (data.requiresVerification && data.email) onVerificationRequired(data.email, data.devVerificationCode); else if (data.user) onSuccess(data.user);
    } catch (error) { notify(error instanceof Error ? error.message : "Authentication failed.", "error"); }
    finally { setBusy(false); }
  }
  async function demo(role: Role) {
    const email = role === "STUDENT" ? "student@skillbridge.demo" : role === "RECRUITER" ? "recruiter@skillbridge.demo" : "admin@skillbridge.demo";
    setBusy(true);
    try { const data = await api<{ user: User; message: string }>("auth/login", { method: "POST", body: JSON.stringify({ email, password: "Demo@123" }) }); notify(`Signed in to the ${role.toLowerCase()} demo.`); onSuccess(data.user); }
    catch (error) { notify(error instanceof Error ? error.message : "Demo login failed.", "error"); }
    finally { setBusy(false); }
  }

  return <main className="auth-page">
    <section className="auth-story"><button className="back-link" onClick={() => onNavigate("home")}><ArrowLeft size={18} />Back to home</button><Brand /><div className="auth-story-copy"><span className="eyebrow light">Connecting skills with opportunities</span><h1>Your next career move starts with one clear step.</h1><p>Explore verified sample opportunities, organize applications, and show your progress from one focused workspace.</p><div className="auth-quote"><p>“The dashboard made my application journey feel manageable instead of overwhelming.”</p><span>Illustrative student feedback</span></div></div></section>
    <section className="auth-form-wrap"><form className="auth-form" onSubmit={submit}><span className="eyebrow">Welcome to SkillBridge</span><h2>{mode === "login" ? "Sign in to your account" : "Create your career account"}</h2><p>{mode === "login" ? "Continue your career journey." : "Join as a student or recruiter. Admin accounts are provisioned separately."}</p>
      {mode === "register" && <><label className="field"><span>Full name</span><div><UserRound /><input required minLength={2} value={form.name} onChange={(event) => update("name", event.target.value)} placeholder="Your full name" /></div></label><div className="role-picker"><button type="button" className={form.role === "STUDENT" ? "active" : ""} onClick={() => update("role", "STUDENT")}>Student</button><button type="button" className={form.role === "RECRUITER" ? "active" : ""} onClick={() => update("role", "RECRUITER")}>Recruiter</button></div>{form.role === "RECRUITER" && <label className="field"><span>Company name</span><input required value={form.company} onChange={(event) => update("company", event.target.value)} placeholder="Company or organization" /></label>}</>}
      <label className="field"><span>Email address</span><div><Mail /><input type="email" required value={form.email} onChange={(event) => update("email", event.target.value)} placeholder="you@example.com" /></div></label>
      <label className="field"><span>Password</span><div><LockKeyhole /><input type={show ? "text" : "password"} required minLength={8} value={form.password} onChange={(event) => update("password", event.target.value)} placeholder="Minimum 8 characters" /><button type="button" aria-label="Show or hide password" onClick={() => setShow(!show)}>{show ? <EyeOff /> : <Eye />}</button></div></label>
      {mode === "register" && <><small className="password-hint">Use uppercase, lowercase and at least one number.</small><label className="field"><span>Confirm password</span><input type="password" required value={form.confirm} onChange={(event) => update("confirm", event.target.value)} placeholder="Repeat your password" /></label><label className="check"><input type="checkbox" checked={form.terms} onChange={(event) => update("terms", event.target.checked)} /><span>I agree to the <button type="button" onClick={() => onNavigate("terms")}>Terms</button> and <button type="button" onClick={() => onNavigate("privacy")}>Privacy Policy</button>.</span></label></>}
      <button className="button primary wide" disabled={busy}>{busy ? "Please wait…" : mode === "login" ? "Sign in" : "Create account"}</button>
      {mode === "login" && <div className="auth-help"><button type="button" onClick={() => onNavigate("forgot-password")}>Forgot password?</button><button type="button" onClick={() => onNavigate("verify-email")}>Verify email</button></div>}
      <p className="auth-switch">{mode === "login" ? "New to SkillBridge?" : "Already have an account?"} <button type="button" onClick={() => onNavigate(mode === "login" ? "register" : "login")}>{mode === "login" ? "Create account" : "Sign in"}</button></p>
      {mode === "login" && <div className="demo-box"><strong>One-click demonstration accounts</strong><p>Sample data only. Password: Demo@123</p><div><button type="button" onClick={() => demo("STUDENT")}>Student demo</button><button type="button" onClick={() => demo("RECRUITER")}>Recruiter demo</button><button type="button" onClick={() => demo("ADMIN")}>Admin demo</button></div></div>}
    </form></section>
  </main>;
}
