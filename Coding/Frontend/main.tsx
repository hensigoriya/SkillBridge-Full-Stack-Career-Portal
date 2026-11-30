import React from "react";
import { createRoot } from "react-dom/client";
import SkillBridgeApp from "@/app/SkillBridgeApp";
import "@/app/globals.css";

createRoot(document.getElementById("root")!).render(
  <React.StrictMode>
    <SkillBridgeApp />
  </React.StrictMode>,
);
