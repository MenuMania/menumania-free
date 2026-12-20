import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import { fileURLToPath } from "node:url";

const glisseDirectory = fileURLToPath(new URL("./node_modules/glisse", import.meta.url));

export default defineConfig({
  plugins: [react()],
  base: "./",
  resolve: {
    alias: {
      glisse: glisseDirectory
    }
  },
  build: {
    outDir: "../public/assets/build",
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      input: "index.html"
    }
  }
});
