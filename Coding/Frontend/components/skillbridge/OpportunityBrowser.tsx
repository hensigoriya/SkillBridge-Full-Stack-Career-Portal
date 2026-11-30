"use client";

import { useCallback, useEffect, useState } from "react";
import { Bookmark, BookmarkCheck, Briefcase, Building2, CalendarDays, Clock3, IndianRupee, MapPin, Search, SlidersHorizontal, X } from "lucide-react";
import { api } from "./api";
import type { Opportunity, User } from "./types";

type Props = {
  kind?: "JOB" | "INTERNSHIP";
  user?: User | null;
  savedOnly?: boolean;
  onAuthNeeded?: () => void;
  notify: (message: string, type?: "ok" | "error") => void;
  refreshKey?: number;
};

export function OpportunityBrowser({ kind, user, savedOnly, onAuthNeeded, notify, refreshKey = 0 }: Props) {
  const [items, setItems] = useState<Opportunity[]>([]);
  const [selected, setSelected] = useState<Opportunity | null>(null);
  const [search, setSearch] = useState("");
  const [location, setLocation] = useState("");
  const [workMode, setWorkMode] = useState("");
  const [page, setPage] = useState(1);
  const [pages, setPages] = useState(1);
  const [loading, setLoading] = useState(true);
  const [coverLetter, setCoverLetter] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    try {
      if (savedOnly) {
        const data = await api<{ items: Opportunity[] }>("saved"); setItems(data.items); setPages(1);
      } else {
        const params = new URLSearchParams({ page: String(page) });
        if (kind) params.set("kind", kind); if (search) params.set("search", search); if (location) params.set("location", location); if (workMode) params.set("workMode", workMode);
        const data = await api<{ items: Opportunity[]; pages: number }>(`opportunities?${params}`); setItems(data.items); setPages(data.pages);
      }
    } catch (error) { notify(error instanceof Error ? error.message : "Unable to load opportunities.", "error"); }
    finally { setLoading(false); }
  }, [kind, location, notify, page, savedOnly, search, workMode]);

  useEffect(() => { const timer = setTimeout(load, 220); return () => clearTimeout(timer); }, [load, refreshKey]);

  async function toggleSave(item: Opportunity) {
    if (!user) return onAuthNeeded?.();
    if (user.role !== "STUDENT") return notify("Only student accounts can save opportunities.", "error");
    try {
      if (item.isSaved) await api(`saved/${item.id}`, { method: "DELETE" });
      else await api("saved", { method: "POST", body: JSON.stringify({ opportunityId: item.id }) });
      notify(item.isSaved ? "Removed from saved opportunities." : "Opportunity saved.");
      setSelected((current) => current?.id === item.id ? { ...current, isSaved: !current.isSaved } : current); load();
    } catch (error) { notify(error instanceof Error ? error.message : "Could not update saved opportunities.", "error"); }
  }

  async function apply(item: Opportunity) {
    if (!user) return onAuthNeeded?.();
    if (user.role !== "STUDENT") return notify("Sign in as a student to apply.", "error");
    try {
      await api("applications", { method: "POST", body: JSON.stringify({ opportunityId: item.id, coverLetter }) });
      notify("Application submitted successfully."); setCoverLetter(""); setSelected({ ...item, hasApplied: true }); load();
    } catch (error) { notify(error instanceof Error ? error.message : "Application could not be submitted.", "error"); }
  }

  return <div className="opportunity-browser">
    {!savedOnly && <div className="filter-bar">
      <label className="search-field"><Search size={18} /><input aria-label="Search opportunities" value={search} onChange={(event) => { setSearch(event.target.value); setPage(1); }} placeholder="Search role, company or skill" /></label>
      <label><MapPin size={17} /><input aria-label="Filter by location" value={location} onChange={(event) => { setLocation(event.target.value); setPage(1); }} placeholder="Location" /></label>
      <label><SlidersHorizontal size={17} /><select aria-label="Filter by work mode" value={workMode} onChange={(event) => { setWorkMode(event.target.value); setPage(1); }}><option value="">All work modes</option><option>Remote</option><option>Hybrid</option><option>On-site</option></select></label>
    </div>}
    {loading ? <div className="card-grid">{Array.from({ length: 6 }).map((_, index) => <div className="opportunity-card skeleton-card" key={index} />)}</div> : items.length === 0 ? <div className="empty-state"><Briefcase size={34} /><h3>No opportunities found</h3><p>Try a broader search or check another category.</p></div> : <div className="card-grid">
      {items.map((item) => <article className="opportunity-card" key={item.id}>
        <div className="card-top"><div className="company-mark">{item.company.slice(0, 2).toUpperCase()}</div><button className="icon-button" aria-label={item.isSaved ? "Remove saved opportunity" : "Save opportunity"} onClick={() => toggleSave(item)}>{item.isSaved ? <BookmarkCheck size={19} /> : <Bookmark size={19} />}</button></div>
        <div><span className="eyebrow">{item.kind === "JOB" ? item.jobType : `${item.duration} internship`}</span><h3>{item.title}</h3><p className="company"><Building2 size={15} />{item.company}</p></div>
        <div className="meta-row"><span><MapPin size={14} />{item.location}</span><span><Briefcase size={14} />{item.workMode}</span></div>
        <p className="line-clamp">{item.description}</p>
        <div className="tag-row">{item.skills.slice(0, 3).map((skill) => <span key={skill}>{skill}</span>)}</div>
        <div className="card-footer"><div><strong>{item.kind === "JOB" ? item.salary || "Salary disclosed later" : item.stipend || "Stipend disclosed later"}</strong><small>Deadline {new Date(item.deadline).toLocaleDateString("en-IN", { day: "numeric", month: "short" })}</small></div><button className="button secondary small" onClick={() => setSelected(item)}>View details</button></div>
      </article>)}
    </div>}
    {!savedOnly && pages > 1 && <div className="pagination"><button disabled={page === 1} onClick={() => setPage((value) => value - 1)}>Previous</button><span>Page {page} of {pages}</span><button disabled={page === pages} onClick={() => setPage((value) => value + 1)}>Next</button></div>}
    {selected && <div className="modal-backdrop" onMouseDown={() => setSelected(null)}><section className="detail-panel" onMouseDown={(event) => event.stopPropagation()} aria-modal="true" role="dialog" aria-label="Opportunity details">
      <button className="modal-close" onClick={() => setSelected(null)} aria-label="Close"><X /></button>
      <div className="detail-hero"><div className="company-mark large">{selected.company.slice(0, 2).toUpperCase()}</div><div><span className="eyebrow">{selected.kind === "JOB" ? "Career opportunity" : "Internship opportunity"}</span><h2>{selected.title}</h2><p>{selected.company}</p></div></div>
      <div className="detail-facts"><span><MapPin />{selected.location}</span><span><Briefcase />{selected.workMode}</span><span><CalendarDays />Apply by {new Date(selected.deadline).toLocaleDateString("en-IN")}</span>{selected.kind === "JOB" ? <span><IndianRupee />{selected.salary || "Not disclosed"}</span> : <span><Clock3 />{selected.duration}</span>}</div>
      <h3>About the opportunity</h3><p>{selected.description}</p>
      <h3>Responsibilities</h3><p>{selected.responsibilities}</p>
      <h3>Requirements</h3><p>{selected.requirements}</p>
      <h3>Skills</h3><div className="tag-row">{selected.skills.map((skill) => <span key={skill}>{skill}</span>)}</div>
      {user?.role === "STUDENT" && !selected.hasApplied && <label className="field full"><span>Short cover note (optional)</span><textarea value={coverLetter} onChange={(event) => setCoverLetter(event.target.value)} placeholder="Why are you a good fit?" /></label>}
      <div className="detail-actions"><button className="button secondary" onClick={() => toggleSave(selected)}>{selected.isSaved ? "Remove saved" : "Save opportunity"}</button><button className="button primary" disabled={Boolean(selected.hasApplied)} onClick={() => apply(selected)}>{selected.hasApplied ? "Application submitted" : "Apply now"}</button></div>
    </section></div>}
  </div>;
}
