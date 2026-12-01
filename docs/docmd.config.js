// docmd.config.js
export default defineConfig({
  title: 'LaraPaper',
  url: 'https://usetrmnl.github.io/larapaper',
  base: '/larapaper/',

  logo: {
    light: 'assets/images/logo-light.svg',
    dark: 'assets/images/logo-dark.svg',
    alt: 'LaraPaper'
  },
  favicon: 'assets/favicon.ico',

  src: 'docs',
  out: 'site',

  layout: {
    spa: true,
    header: {
      enabled: true,
    },
    sidebar: {
      collapsible: true,
      defaultCollapsed: false,
    },
    optionsMenu: {
      position: 'sidebar-top',
      components: {
        search: true,
        themeSwitch: true,
        sponsor: "https://buymeacoffee.com/bnussbau",
      },
    },
    footer: {
      style: 'minimal',
      content:
        '© ' +
        new Date().getFullYear() +
        ' LaraPaper · bnussbau · MIT',
      branding: true,
    },
  },

  theme: {
    name: 'default',
    appearance: 'system',
    codeHighlight: true,
    customCss: ['/assets/css/brand.css'],
  },

  minify: true,
  autoTitleFromH1: true,
  copyCode: true,
  pageNavigation: true,

  redirects: {
    '/posts/100-releases.html': 'https://usetrmnl.github.io/larapaper/posts/100-releases/',
    '/posts/one-year-larapaper.html': 'https://usetrmnl.github.io/larapaper/posts/one-year-larapaper/',
  },

  navigation: [
    { title: 'Introduction', path: '/', icon: 'home' },
    {
      title: 'Getting Started',
      icon: 'rocket',
      collapsible: true,
      children: [
        { title: 'Hosting', path: '/getting-started/installation', icon: 'download' },
        { title: 'Home Assistant', path: '/getting-started/home-assistant', icon: 'house' },
        { title: 'Requirements (Bare-Metal)', path: '/getting-started/requirements', icon: 'list-checks' },
        {
          title: 'Environment variables',
          path: '/getting-started/environment-variables',
          icon: 'settings',
        },
        {
          title: 'Authentication',
          path: '/getting-started/authentication',
          icon: 'key-round',
        },
        {
          title: 'Connecting devices',
          path: '/getting-started/connecting-devices',
          icon: 'monitor-smartphone',
        },
      ],
    },
    {
      title: 'Usage',
      icon: 'play',
      collapsible: true,
      children: [
        { title: 'Generating screens', path: '/usage/generating-screens', icon: 'image' },
        { title: 'Cloud proxy', path: '/usage/cloud-proxy', icon: 'cloud' },
        { title: 'Demo plugins', path: '/usage/demo-plugins', icon: 'puzzle' },
        { title: 'Transform', path: '/usage/transform', icon: 'braces' },
        { title: 'Transform providers', path: '/usage/transform-provider', icon: 'server' },
      ],
    },
    {
      title: 'Lab',
      icon: 'flask-conical',
      collapsible: true,
      children: [
        { title: 'Experimental features', path: '/lab', icon: 'flask-conical' },
        { title: 'MCP Server', path: '/lab/mcp', icon: 'bot' },
        { title: 'Pre-render playlist items', path: '/lab/prerender-playlist-items', icon: 'image' },
        { title: 'Chromium over a pipe', path: '/lab/puppeteer-pipe', icon: 'cable' },
      ],
    },
    {
      title: 'Development',
      icon: 'code',
      collapsible: true,
      children: [
        { title: 'Local setup', path: '/development/local-setup', icon: 'terminal' },
        { title: 'Docker', path: '/development/docker', icon: 'container' },
        { title: 'Devcontainer', path: '/development/devcontainer', icon: 'box' },
      ],
    },
    {
      title: 'Guides',
      icon: 'book-open',
      collapsible: true,
      children: [
        { title: 'Native plugins', path: '/guides/native-plugins', icon: 'plug' },
      ],
    },
    {
      title: 'Blog',
      icon: 'newspaper',
      collapsible: true,
      children: [
        {
          title: '100 Releases of LaraPaper',
          path: '/posts/100-releases',
          icon: 'sparkles',
        },
        {
          title: 'One Year of LaraPaper',
          path: '/posts/one-year-larapaper',
          icon: 'calendar',
        },
      ],
    },
    { title: 'Support', path: '/support', icon: 'heart' },
    {
      title: 'GitHub',
      path: 'https://github.com/usetrmnl/larapaper',
      icon: 'github',
      external: true,
    },
  ],

  plugins: {
    ai: {
      assistant: true,
      projectId: 'docmd_kke9pivcmuzj4ww4'
    },
    seo: {
      defaultDescription:
        'LaraPaper is a self-hostable Bring Your Own Server (BYOS) implementation for TRMNL e-paper devices, built with Laravel.',
      openGraph: {
        defaultImage: '/assets/images/one-year-larapaper.jpg',
      },
      twitter: { cardType: 'summary_large_image' },
    },
    sitemap: { defaultChangefreq: 'weekly' },
    search: {},
    mermaid: {},
    llms: {},
  },

  editLink: {
    enabled: true,
    baseUrl: 'https://github.com/usetrmnl/larapaper/edit/main/docs/docs',
    text: 'Edit this page',
  },
});
