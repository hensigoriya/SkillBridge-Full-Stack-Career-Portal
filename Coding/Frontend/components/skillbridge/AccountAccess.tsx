"use client";

import { useEffect, useState } from "react";
import { ArrowLeft, KeyRound, Mail, ShieldCheck } from "lucide-react";
import { api } from "./api";
import { Brand } from "./Brand";
import type { PublicPage, User } from "./types";

type Mode = "verify-email" | "forgot-password" | "reset-password";
type Result = { message: string; user?: User; devVerificationCode?: string };

export function AccountAccess({ mode, initialEmail, initialCode, navigate, onSuccess, notify }: { mode: Mode; initialEmail: string; initialCode: string; navigate: (page: PublicPage) => void; onSuccess: (user: User) => void; notify: (message: string, type?: "ok" | "error") => void }) {
  const [email, setEmail] = useState(initialEmail);
  const [code, setCode] = useState(initialCode);
  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [busy, setBusy] = useState(false);
  const [devCode, setDevCode] = useState(initialCode);

  useEffect(() => {
    if (initialEmail) setEmail(initialEmail);
    if (initialCode) {
      setCode(initialCode);
      setDevCode(initialCode);
    }
  }, [initialEmail, initialCode]);

  async function submit(event: React.FormEvent) {
    event.preventDefault(); setBusy(true);
    try {
      if (mode === "verify-email") {
        const result = await api<Result>("auth/verify-email", { method: "POST", body: JSON.stringify({ email, code }) });
        notify(result.message); if (result.user) onSuccess(result.user);
      } else if (mode === "forgot-password") {
        const result = await api<Result>("auth/forgot-password", { method: "POST", body: JSON.stringify({ email }) });
        notify(result.message); setDevCode(result.devVerificationCode || ""); setCode(result.devVerificationCode || ""); navigate("reset-password");
      } else {
        if (password !== confirm) throw new Error("Passwords do not match.");
        const result = await api<Result>("auth/reset-password", { method: "POST", body: JSON.stringify({ email, code, password }) });
        notify(result.message); navigate("login");
      }
    } catch (error) { notify(error instanceof Error ? error.message : "Request failed.", "error"); }
    finally { setBusy(false); }
  }

  async function resend() {
    setBusy(true);
    try { const result = await api<Result>("auth/resend-verification", { method: "POST", body: JSON.stringify({ email }) }); setDevCode(result.devVerificationCode || ""); setCode(result.devVerificationCode || ""); notify(result.message); }
    catch (error) { notify(error instanceof Error ? error.message : "Could not resend the code.", "error"); }
    finally { setBusy(false); }
  }

  const title = mode === "verify-email" ? "Verify your email" : mode === "forgot-password" ? "Recover your account" : "Choose a new password";
  return <main className="access-page"><button className="back-link standalone" onClick={() => navigate("login")}><ArrowLeft size={18} />Back to sign in</button><section className="access-card"><Brand /><div className="access-icon">{mode === "verify-email" ? <ShieldCheck /> : <KeyRound />}</div><span className="eyebrow">Account security</span><h1>{title}</h1><p>{mode === "verify-email" ? "Enter the newest six-digit code sent to your inbox. It stays valid for 60 minutes; requesting another code replaces the previous one." : mode === "forgot-password" ? "Enter your verified email address and we will send a reset code valid for 60 minutes." : "Enter the newest reset code and a strong new password."}</p>
    <form onSubmit={submit}><label className="field"><span>Email address</span><div><Mail /><input type="email" required value={email} onChange={(event) => setEmail(event.target.value)} /></div></label>{mode !== "forgot-password" && <label className="field"><span>Six-digit code</span><input inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required value={code} onChange={(event) => setCode(event.target.value.replace(/\D/g, ""))} /></label>}{mode === "reset-password" && <><label className="field"><span>New password</span><input type="password" required minLength={8} value={password} onChange={(event) => setPassword(event.target.value)} /></label><label className="field"><span>Confirm new password</span><input type="password" required value={confirm} onChange={(event) => setConfirm(event.target.value)} /></label></>}<button className="button primary wide" disabled={busy}>{busy ? "Please wait…" : mode === "verify-email" ? "Verify email" : mode === "forgot-password" ? "Send reset code" : "Reset password"}</button></form>
    {devCode && <div className="dev-code"><strong>Local development code</strong><span>{devCode}</span><small>Displayed only on localhost because Gmail credentials are not configured.</small></div>}
    {mode === "verify-email" && <button className="text-button access-action" disabled={busy || !email} onClick={resend}>Send a new code</button>}
  </section></main>;
}
