import path from "node:path";
import { fileURLToPath } from "node:url";
import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";

const projectDirectory = path.dirname(fileURLToPath(import.meta.url));

export default defineConfig({
  root: projectDirectory,
  plugins: [react(), tailwindcss()],
  resolve: { alias: { "@": projectDirectory } },
  build: {
    outDir: path.resolve(projectDirectory, "dist"),
    emptyOutDir: true,
    sourcemap: false,
  },
});
