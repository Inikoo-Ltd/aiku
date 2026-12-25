/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 05 Feb 2024 10:38:26 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import i18n from "laravel-vue-i18n/vite";
import { fileURLToPath, URL } from "node:url";
import { langFilter, faPerIconImports, FA_COMMONJS_OPTIONS, withSharedLangFiles, mediapipeVisionWasm, rtlStylesheetTwins, isOnDemandDateLocale, withoutDarkView } from "./vite.app-plugins.mjs";
import path from "node:path";
import { analyzer } from 'vite-bundle-analyzer'
import tailwindcss from 'tailwindcss';
import tailwindcssNesting from 'tailwindcss/nesting';
import autoprefixer from 'autoprefixer';
import { createRequire } from "node:module";

/* A plain import would be inlined by the esbuild pass vite runs over this config, breaking
 * the helper's own require calls. */
const retinaModuleGraph = createRequire(path.join(process.cwd(), "vite.retina.config.mjs"))("./app-module-graph.cjs").retina;


export default defineConfig(
  {
    cacheDir: "node_modules/.vite-retina",
    server : {
      cors   : true,
      watch: {
        usePolling: false,
        ignored: ["**/storage/media/**", "**/vendor/**", "**/apps/**"]
      }
    },
    plugins: [
      withoutDarkView(),
      laravel({
                hotFile       : "public/retina.hot",
                buildDirectory: "retina",
                input         : "resources/js/app-retina.js",
                ssr           : "resources/js/ssr-retina.js",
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
      langFilter(retinaModuleGraph),
      faPerIconImports(),
      rtlStylesheetTwins(),
      mediapipeVisionWasm()
       //, analyzer()
    ],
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
      devSourcemap : true,
      commonjsOptions: FA_COMMONJS_OPTIONS,
      rollupOptions: {
        output: {
          manualChunks(id, meta) {
            if (id.includes("node_modules") &&
              !id.includes("sentry") && !id.includes("node_modules/primevue/") && !isOnDemandDateLocale(id, meta)) {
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
        plugins: [
          tailwindcssNesting,
          tailwindcss({ config: "tailwind.retina.config.js" }),
          autoprefixer
        ],
      },
      preprocessorOptions: {
        scss: {
          silenceDeprecations: ["legacy-js-api"]
        }
      }
    }
  });
