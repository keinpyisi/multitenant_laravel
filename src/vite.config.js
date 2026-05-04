import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import fs from 'fs';
import path from 'path';

// Docker用

// function getAllJsEntriesExceptApp() {
//   const base = 'resources/js';
//   const fullPath = path.resolve(__dirname, base);

//   const walkDir = (dir) => {
//     let results = [];
//     fs.readdirSync(dir).forEach((file) => {
//       const full = path.join(dir, file);
//       const stat = fs.statSync(full);
//       if (stat && stat.isDirectory()) {
//         results = results.concat(walkDir(full));
//       } else if (file.endsWith('.js') && file !== 'app.js') {
//         results.push(path.relative(__dirname, full).replace(/\\/g, '/'));
//       }
//     });
//     return results;
//   };

//   return walkDir(fullPath);
// }
function getTenantPageEntries() {
  // Scan only tenant JS, not everything
  const base = 'resources/js/tenants';
  const fullPath = path.resolve(__dirname, base);

  const walkDir = (dir) => {
    let results = [];
    fs.readdirSync(dir).forEach((file) => {
      const full = path.join(dir, file);
      const stat = fs.statSync(full);

      if (stat && stat.isDirectory()) {
        results = results.concat(walkDir(full));
      } else if (
        file.endsWith('.js') &&
        (
          file === 'index.js' ||            // e.g. tenants/orders/index.js
          file === 'default.js' ||          // e.g. tenants/orders/default.js
          file === 'default_request.js'     // e.g. tenants/order_request/default_request.js
        )
      ) {
        // store path relative to project root
        results.push(path.relative(__dirname, full).replace(/\\/g, '/'));
      }
    });
    return results;
  };

  return walkDir(fullPath);
}
function getAdminPageEntries() {
  // Scan admin JS entries
  const base = 'resources/js/admins';
  const fullPath = path.resolve(__dirname, base);

  if (!fs.existsSync(fullPath)) return [];

  const walkDir = (dir) => {
    let results = [];
    fs.readdirSync(dir).forEach((file) => {
      const full = path.join(dir, file);
      const stat = fs.statSync(full);

      if (stat && stat.isDirectory()) {
        results = results.concat(walkDir(full));
      } else if (
        file.endsWith('.js')
      ) {
        results.push(path.relative(__dirname, full).replace(/\\/g, '/'));
      }
    });
    return results;
  };

  return walkDir(fullPath);
}


export default defineConfig(({ mode }) => {
  // もし環境変数が必要なら（loadEnvを活かす例）
  const env = loadEnv(mode, process.cwd(), '');

  return {
    plugins: [
      laravel({
        input: [
          'resources/css/app.css',
          'resources/js/app.js',
          'resources/css/tenants/app.css',
          'resources/js/tenants/app.js',
          //...getAllJsEntriesExceptApp(), // auto-inject entries
          ...getTenantPageEntries(),
          ...getAdminPageEntries(),
        ],
        refresh: true,
      }),
    ],

    server: {
      host: '0.0.0.0',
      port: 5173,
      hmr: {
        host: 'localhost',
      },
      watch: {
        usePolling: false,
        poll: 1000,
      },
      cors: true,
    },

    // ここはトップレベルに
    optimizeDeps: {
      include: ['vue'],
    },

    resolve: {
      alias: {
        '@': path.resolve(__dirname, 'resources/js'),
      },
    },

    // Laravel の public/build を使うならこれでOK
    base: '/build/',

    css: {
      lightningcss: {
        errorRecovery: true,
      },
    },

    build: {
      cssMinify: 'esbuild',
      assetsDir: 'assets',
      cssCodeSplit: true,
      sourcemap: true,
      chunkSizeWarningLimit: 900,
      rollupOptions: {
        output: {
          manualChunks(id) {
            if (id.includes('node_modules')) {
              // Individual large libraries
              if (id.includes('@mermaid-js/parser')) return 'vendor-mermaid-parser';
              if (id.includes('mermaid') || id.includes('dagre-d3-es') || id.includes('roughjs')) return 'vendor-mermaid';
              if (id.includes('katex')) return 'vendor-katex';
              if (id.includes('apexcharts')) return 'vendor-apexcharts';
              if (id.includes('pdfjs-dist')) return 'vendor-pdfjs';
              if (id.includes('codemirror') || id.includes('@codemirror')) return 'vendor-codemirror';
              if (id.includes('vscode')) return 'vendor-vscode';
              if (id.includes('firebase') || id.includes('@firebase')) return 'vendor-firebase';
              if (id.includes('zxing') || id.includes('@zxing')) return 'vendor-zxing';
              if (id.includes('moment')) return 'vendor-moment';
              if (id.includes('dayjs')) return 'vendor-dayjs';
              if (id.includes('jquery')) return 'vendor-jquery';
              if (id.includes('flatpickr')) return 'vendor-flatpickr';
              if (id.includes('fontawesome') || id.includes('@fortawesome')) return 'vendor-fontawesome';
              if (id.includes('alpinejs') || id.includes('@alpinejs')) return 'vendor-alpine';
              if (id.includes('sweetalert2')) return 'vendor-sweetalert2';
              if (id.includes('d3') || id.includes('robust-predicates')) return 'vendor-d3';
              if (id.includes('cytoscape')) return 'vendor-cytoscape';
              if (id.includes('lodash')) return 'vendor-lodash';
              if (id.includes('marked')) return 'vendor-marked';
              if (id.includes('axios')) return 'vendor-axios';
              if (id.includes('pusher')) return 'vendor-pusher';
              if (id.includes('laravel-echo')) return 'vendor-echo';
              if (id.includes('toastr')) return 'vendor-toastr';
              if (id.includes('jsbarcode')) return 'vendor-jsbarcode';

              // Specific Mermaid dependencies that weigh down the core
              if (id.includes('dagre')) return 'vendor-dagre';
              if (id.includes('dompurify')) return 'vendor-dompurify';
              if (id.includes('re2js')) return 'vendor-re2js';
              if (id.includes('braintree')) return 'vendor-braintree';
              if (id.includes('stylis') || id.includes('khroma') || id.includes('color-name')) return 'vendor-render-utils';

              return 'vendor-core'; // residual small utils
            }
          },
          chunkFileNames: 'assets/[name]-[hash].js',
          entryFileNames: 'assets/[name]-[hash].js',
          assetFileNames: 'assets/[name]-[hash][extname]',
        },
      },
    },
  };
});
