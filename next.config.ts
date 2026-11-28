import type { NextConfig } from 'next';
const githubPages = process.env.TONY_GITHUB_PAGES === 'true';
const stackcp = process.env.TONY_STACKCP === 'true';
if (githubPages && stackcp) throw new Error('Elige un solo destino para la exportación: StackCP o GitHub Pages.');
const staticExport = githubPages || stackcp;
if(process.env.NEXT_PUBLIC_TONY_AUTH_ENABLED==='true'&&!stackcp&&!process.env.NEXT_PUBLIC_TONY_API_BASE)throw new Error('Account login requires NEXT_PUBLIC_TONY_API_BASE. Configure PHP email before enabling accounts.');
const nextConfig: NextConfig = {
  poweredByHeader: false,
  devIndicators: false,
  ...(staticExport ? { output: 'export' as const, trailingSlash: true } : {}),
  ...(githubPages ? { basePath: '/TonySport' } : {}),
  ...(stackcp ? { distDir: 'out-stackcp' } : {}),
  env: {
    TONY_ASSET_BASE: githubPages ? '/TonySport' : '',
    ...(stackcp ? { NEXT_PUBLIC_TONY_MOCKUP_BASE: '/mockup-web', NEXT_PUBLIC_TONY_API_BASE: '/pedido-api' } : {}),
  },
  images: { qualities: [75,85,90], ...(staticExport ? { unoptimized: true } : {}) },
};
export default nextConfig;
