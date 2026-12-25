/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 12 Sep 2023 20:46:11 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import i18n from "laravel-vue-i18n/vite";
import { fileURLToPath, URL } from "node:url";
import path from "node:path";
import tailwindcss from 'tailwindcss';
import { analyzer } from 'vite-bundle-analyzer'
import { langFilter, faPerIconImports, FA_COMMONJS_OPTIONS, withSharedLangFiles, rtlStylesheetTwins, isOnDemandDateLocale, withoutDarkView } from "./vite.app-plugins.mjs";
import { createRequire } from "node:module";

/* A plain import would be inlined by the esbuild pass vite runs over this config, breaking
 * the helper's own require calls. */
const irisModuleGraph = createRequire(path.join(process.cwd(), "vite.iris.config.mjs"))("./app-module-graph.cjs").iris;

export default defineConfig(({ isSsrBuild }) =>
  ({
    cacheDir: "node_modules/.vite-iris",
    server : {
      cors : true,
      watch: {
        usePolling: false,
        ignored: ["**/storage/media/**", "**/vendor/**", "**/apps/**"]
      }
    },
    plugins: [
      withoutDarkView(),
      laravel({
                hotFile       : "public/iris.hot",
                buildDirectory: "iris",
                input         : [
                  "resources/css/app.css",
                  "resources/js/app-iris.js"
                ],
                ssr           : "resources/js/ssr-iris.js",
                refresh       : true
              }),
      vue({
            template: {
              transformAssetUrls: {
                base           : null,
                includeAbsolute: false
              }
            }
          }),
      withSharedLangFiles(i18n()),
      langFilter(irisModuleGraph),
      faPerIconImports(),
      rtlStylesheetTwins()
     // , analyzer()
    ],
    ssr    : {
      noExternal: ["vue-countup-v3", "floating-vue", "tailwindcss", "@fortawesome/*"]
    },
    resolve: {
      alias: {
        "@": fileURLToPath(new URL("./resources/js", import.meta.url)),
        "@iris": fileURLToPath(new URL("./resources/js/Iris", import.meta.url)),
        "@common": fileURLToPath(new URL("./resources/js/Common", import.meta.url)),
        "@fad"  : fileURLToPath(
          new URL("./private/fa/pro-duotone-svg-icons",
                  import.meta.url)),
        "@fal"  : fileURLToPath(
          new URL("./private/fa/pro-light-svg-icons",
                  import.meta.url)),
        "@far"  : fileURLToPath(
          new URL("./private/fa/pro-regular-svg-icons",
                  import.meta.url)),
        "@fas"  : fileURLToPath(
          new URL("./private/fa/pro-solid-svg-icons",
                  import.meta.url)),
        "@fonts": fileURLToPath(new URL("./public/assets/Fonts/", import.meta.url)),
        "@art"  : fileURLToPath(new URL("./public/art/", import.meta.url))
      }
    },
    build  : {
      sourcemap    : true,
      reportCompressedSize: false,
      // transpile: ["@fortawesome/vue-fontawesome", "@fortawesome/fontawesome-svg-core"],        
      devSourcemap : true,
      commonjsOptions: FA_COMMONJS_OPTIONS,
      rollupOptions: {
        output: {
          manualChunks(id, meta) {
            if (id.includes("node_modules") && !id.includes('sentry') && !id.includes('node_modules/primevue/') && !isOnDemandDateLocale(id, meta)) {
              return id.toString().
                split("node_modules/")[1].split(
                "/")[0].toString();
            }
          }
        }
      }
    },
    css    : {
      postcss: {
        plugins: [tailwindcss({ config: "tailwind.iris.config.js" })],
      },
      preprocessorOptions: {
        scss: {
          silenceDeprecations: ["legacy-js-api"]
        }
      }
    }
  }));
