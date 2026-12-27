/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 04 Sep 2023 12:16:07 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

import { defineConfig, loadEnv } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import i18n from "laravel-vue-i18n/vite";
import { withSharedLangFiles, englishOverridesOnly, faPerIconImports, BROWSER_TARGET, langFilter, serverPlainStrings, startUpChunks, mediapipeVisionWasm, rtlStylesheetTwins, nightStylesheetTwins } from "./vite.app-plugins.mjs";
import { fileURLToPath, URL } from "node:url";
import path from "node:path";
import { createRequire } from "node:module";
import tailwindcss from "tailwindcss";
import tailwindcssNesting from "tailwindcss/nesting";
import autoprefixer from "autoprefixer";

/* A plain import would be inlined by the esbuild pass vite runs over this config, breaking
 * the helper's own require calls. */
const grpModuleGraph = createRequire(path.join(process.cwd(), "vite.grp.config.mjs"))("./app-module-graph.cjs").grp;

const ENTRIES = ["resources/js/app-grp.js", "resources/js/VerbaNotes/app-notes.ts"];

export default ({ mode }) => {
  process.env = { ...process.env, ...loadEnv(mode, process.cwd()) };

  return defineConfig(
    {
      cacheDir: "node_modules/.vite-grp",
      server : {
        cors : true,
        watch: {
          usePolling: false,
          ignored: ["**/storage/media/**", "**/vendor/**", "**/apps/**"]
        }
      },
      plugins: [
        laravel({
                  hotFile       : "public/grp.hot",
                  buildDirectory: "grp",
                  input         : ENTRIES,
                  ssr           : "resources/js/ssr-grp.js",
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
        langFilter(grpModuleGraph, serverPlainStrings()),
        englishOverridesOnly(),
        faPerIconImports(),
        mediapipeVisionWasm(),
        rtlStylesheetTwins(),
        nightStylesheetTwins()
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

      build: {
        sourcemap    : true,
        reportCompressedSize: false,
        devSourcemap : true,
        target       : BROWSER_TARGET,
        cssMinify    : "esbuild",
        rollupOptions: {
          output: {
            assetFileNames(assetInfo) {
              const assetName = assetInfo.names?.[0] ?? assetInfo.name ?? "";

              return assetName.endsWith(".mjs")
                ? "assets/[name]-[hash].js"
                : "assets/[name]-[hash][extname]";
            },
            /* sentry in vendor chunks is a circular chunk (@sentry-internal -> @sentry). primevue
             * builds clean there (main file -20 KB compressed) but has not been tried in a browser. */
            codeSplitting: startUpChunks({ excluded: ["sentry", "node_modules/primevue/"], entries: ENTRIES })
          }
        }
      },
      css  : {
        postcss: {
          plugins: [
            tailwindcssNesting,
            tailwindcss({ config: "tailwind.grp.config.js" }),
            autoprefixer
          ]
        },
        preprocessorOptions: {
          scss: {
            silenceDeprecations: ["legacy-js-api"]
          }
        }
      }
    }
  );
}
