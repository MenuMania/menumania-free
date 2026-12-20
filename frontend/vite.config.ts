import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

export default defineConfig({
  plugins: [react()],
  base: "./",
  build: {
    outDir: "../public/assets/build",
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      input: "index.html"
    }
  }
});
