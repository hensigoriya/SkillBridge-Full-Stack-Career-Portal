"use client";

import { useCallback, useEffect, useState } from "react";
import { CheckCircle2, XCircle } from "lucide-react";
import { api } from "@/components/skillbridge/api";
import { AuthPanel } from "@/components/skillbridge/AuthPanel";
import { AccountAccess } from "@/components/skillbridge/AccountAccess";
import { Dashboard } from "@/components/skillbridge/Dashboard";
import { Landing } from "@/components/skillbridge/Landing";
import { Brand } from "@/components/skillbridge/Brand";
import type { PublicPage, User } from "@/components/skillbridge/types";

const pagePaths: Record<PublicPage, string> = { home: "/", jobs: "/jobs", internships: "/internships", about: "/about", contact: "/contact", login: "/login", register: "/register", "verify-email": "/verify-email", "forgot-password": "/forgot-password", "reset-password": "/reset-password", terms: "/terms", privacy: "/privacy" };
const pathPages = Object.fromEntries(Object.entries(pagePaths).map(([page, path]) => [path, page])) as Record<string, PublicPage>;

export default function SkillBridgeApp({ initialPage = "home" }: { initialPage?: PublicPage }) {
  const [user, setUser] = useState<User | null>(null);
  const [page, setPage] = useState<PublicPage>(initialPage);
  const [pendingEmail, setPendingEmail] = useState("");
  const [pendingCode, setPendingCode] = useState("");
  const [loading, setLoading] = useState(true);
  const [dark, setDark] = useState(() => typeof window !== "undefined" && localStorage.getItem("skillbridge-theme") === "dark");
  const [toast, setToast] = useState<{ message: string; type: "ok" | "error" } | null>(null);

  const notify = useCallback((message: string, type: "ok" | "error" = "ok") => {
    setToast({ message, type }); window.setTimeout(() => setToast(null), 3600);
  }, []);

  useEffect(() => {
    document.documentElement.dataset.theme = dark ? "dark" : "light";
  }, [dark]);

  useEffect(() => {
    api<{ user: User | null }>("auth/me").then((data) => setUser(data.user)).catch(() => setUser(null)).finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    if (window.location.pathname !== pagePaths["verify-email"]) return;
    const params = new URLSearchParams(window.location.search);
    const email = params.get("email")?.trim() || "";
    const code = params.get("code")?.replace(/\D/g, "").slice(0, 6) || "";
    if (email) setPendingEmail(email);
    if (code) setPendingCode(code);
    setPage("verify-email");
  }, []);

  useEffect(() => {
    const onPopState = () => setPage(pathPages[window.location.pathname] || "home");
    window.addEventListener("popstate", onPopState); return () => window.removeEventListener("popstate", onPopState);
  }, []);

  const navigate = useCallback((next: PublicPage) => {
    setPage(next); const path = pagePaths[next]; if (window.location.pathname !== path) window.history.pushState({}, "", path); window.scrollTo({ top: 0, behavior: "smooth" });
  }, []);

  const verificationRequired = (email: string, code = "") => { setPendingEmail(email); setPendingCode(code); navigate("verify-email"); };

  const toggleTheme = () => setDark((current) => {
    const next = !current; localStorage.setItem("skillbridge-theme", next ? "dark" : "light"); document.documentElement.dataset.theme = next ? "dark" : "light"; return next;
  });

  if (loading) return <main className="app-loading"><Brand /><div className="spinner" /><p>Preparing your career workspace…</p></main>;
  return <>
    {user ? <Dashboard user={user} setUser={setUser} notify={notify} dark={dark} toggleTheme={toggleTheme} /> : page === "login" || page === "register" ? <AuthPanel mode={page} onNavigate={navigate} onSuccess={setUser} onVerificationRequired={verificationRequired} notify={notify} /> : page === "verify-email" || page === "forgot-password" || page === "reset-password" ? <AccountAccess mode={page} initialEmail={pendingEmail} initialCode={pendingCode} navigate={navigate} onSuccess={setUser} notify={notify} /> : <Landing page={page} user={user} navigate={navigate} notify={notify} dark={dark} toggleTheme={toggleTheme} />}
    {toast && <div className={`toast ${toast.type}`}>{toast.type === "ok" ? <CheckCircle2 /> : <XCircle />}<span>{toast.message}</span></div>}
  </>;
}
