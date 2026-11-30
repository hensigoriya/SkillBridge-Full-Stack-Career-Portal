import { BriefcaseBusiness } from "lucide-react";

export function Brand({ compact = false }: { compact?: boolean }) {
  return <div className="brand"><span className="brand-mark"><BriefcaseBusiness size={compact ? 18 : 21} /></span>{!compact && <span>Skill<span>Bridge</span></span>}</div>;
}
