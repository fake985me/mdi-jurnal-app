import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";

export default defineConfig({
    server: {
        host: "127.0.0.1",
        port: 5173,
        strictPort: true,
        cors: {
            origin: [
                "http://127.0.0.1:8000",
                "http://localhost:8000",
                "http://127.0.0.1:8010",
                "http://localhost:8010",
            ],
        },
    },
    plugins: [
        laravel({
            input: ["resources/css/app.css", "resources/js/app.js"],
            refresh: true,
        }),
        vue(),
    ],
    resolve: {
        alias: {
            "@": "/resources/js/",
        },
    },
    optimizeDeps: {
        include: ["apexcharts", "vue3-apexcharts"],
    },
    build: {
        // Open tabs can still request chunks from the preceding build.
        emptyOutDir: false,
        chunkSizeWarningLimit: 1500, // Naikkan batas dari default 500 KB → 1.5MB
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes("node_modules")) {
                        if (id.includes("vue")) return "vue";
                        if (id.includes("chart.js")) return "chart";
                        if (id.includes("axios")) return "axios";
                        return "vendor";
                    }
                },
            },
        },
    },
});
