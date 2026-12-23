<script setup lang="ts">
import { ref } from "vue";
import { withBase } from "vitepress";

const command = "composer create-project studiometa/foehn-starter my-site";
const copied = ref(false);
const cmd = ref<HTMLElement | null>(null);
const video = ref<HTMLVideoElement | null>(null);

// Start times of the parts of the video, in seconds.
const chapters = [
  { time: 10, label: "Attributes" },
  { time: 30, label: "CLI" },
  { time: 49, label: "Blocks and pages" },
  { time: 76, label: "Page cache" },
  { time: 87, label: "Diagnostics" },
  { time: 94, label: "Deploy and agents" },
  { time: 104, label: "Translate" },
];

const format = (s: number) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, "0")}`;

function play(time?: number) {
  if (!video.value) return;
  if (time !== undefined) video.value.currentTime = time;
  video.value.play().catch(() => {});
}

async function copy() {
  try {
    await navigator.clipboard.writeText(command);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1600);
  } catch {
    // Without clipboard access, select the command so the reader can copy it.
    const selection = window.getSelection();
    if (cmd.value && selection) {
      const range = document.createRange();
      range.selectNodeContents(cmd.value);
      selection.removeAllRanges();
      selection.addRange(range);
    }
  }
}

const icon = (d: string) =>
  `<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;

const features = [
  {
    icon: icon('<path d="M4 7V4h3M20 7V4h-3M4 17v3h3M20 17v3h-3M9 12h6M12 9v6"/>'),
    title: "Attributes, no registration",
    details: "Put an attribute on a class. Discovery finds it and registers it with WordPress on the right hook.",
    link: "/guide/discovery",
    more: "Discovery",
  },
  {
    icon: icon(
      '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
    ),
    title: "Post types and queries",
    details: "Post types, meta and taxonomies on Timber models, with fluent queries.",
    link: "/guide/post-types",
    more: "Post types",
  },
  {
    icon: icon(
      '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/>',
    ),
    title: "Blocks",
    details: "Native blocks with Twig templates, edited in place in the editor, with the Interactivity API.",
    link: "/guide/native-blocks",
    more: "Native blocks",
  },
  {
    icon: icon('<path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>'),
    title: "Page cache and images",
    details: "Static pages that nginx serves without PHP, and image transforms from the bucket.",
    link: "/guide/page-cache",
    more: "Page cache",
  },
  {
    icon: icon('<path d="M3 5h8M7 3v2M5 5c0 4 3 7 6 8M10 5c-1 4-4 7-7 8"/><path d="M13 21l4-10 4 10M14.5 17.5h5"/>'),
    title: "Translate the whole site",
    details:
      "Posts, terms, menus and theme strings, translated on the server with a local engine. No text leaves the server.",
    link: "/guide/translate",
    more: "Translate",
  },
  {
    icon: icon('<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4M11 8v3M11 14h.01"/>'),
    title: "Diagnostics",
    details:
      "WP-CLI commands that show what the project declares, the last PHP and browser errors and what a request ran.",
    link: "/guide/cli-diagnostics",
    more: "Diagnostic commands",
  },
  {
    icon: icon(
      '<rect x="4" y="7" width="16" height="12" rx="3"/><path d="M12 3v4"/><circle cx="9" cy="13" r="1"/><circle cx="15" cy="13" r="1"/>',
    ),
    title: "Ready for AI agents",
    details: "Agent skills ship with each package. Abilities let an agent find and run the tasks of a site through MCP.",
    link: "/guide/ai-agents",
    more: "AI agents",
  },
  {
    icon: icon('<path d="M4 17l6-6-6-6M12 19h8"/>'),
    title: "Scaffold, migrate, seed",
    details: "Make classes, run migrations and fill the database with seeders from WP-CLI.",
    link: "/guide/cli-scaffolding",
    more: "CLI commands",
  },
  {
    icon: icon('<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/>'),
    title: "Runtime image and deploy",
    details:
      "A published WordPress image with the page cache, media proxy and backup rules, and one command to deploy.",
    link: "/guide/docker-image",
    more: "Docker image",
  },
];

const tabs = [
  { id: "event", label: "Event.php" },
  { id: "block", label: "UpcomingEventsBlock.php" },
  { id: "hooks", label: "ThemeHooks.php" },
];
const tab = ref("event");
const tabEls = ref<HTMLButtonElement[]>([]);

function onTabKey(event: KeyboardEvent, index: number) {
  const step = event.key === "ArrowRight" ? 1 : event.key === "ArrowLeft" ? -1 : 0;
  if (!step) return;
  const next = (index + step + tabs.length) % tabs.length;
  tab.value = tabs[next].id;
  tabEls.value[next]?.focus();
}

const credits = [
  { name: "Tempest", by: "Brent Roose", href: "https://tempestphp.com" },
  { name: "Timber", by: "Upstatement", href: "https://timber.github.io/docs/" },
  { name: "Acorn", href: "https://roots.io/acorn/" },
  { name: "Symfony", href: "https://symfony.com" },
  { name: "ACF Builder", href: "https://github.com/StoutLogic/acf-builder" },
  { name: "Pest", href: "https://pestphp.com" },
  { name: "Mago", href: "https://github.com/carthage-software/mago" },
];
</script>

<template>
  <div class="home">
    <section class="hero">
      <div class="wrap">
        <div class="hero-text">
          <a class="badge" :href="withBase('/guide/translate')"><i />New: translate a whole site on the server</a>
          <h1>Modern WordPress development, <span>with attributes.</span></h1>
          <p>
            Put an attribute on a class. Føhn finds it and registers your hooks, post types, blocks and commands with
            WordPress. Then cache, translate, deploy and debug the site with the same tools.
          </p>
          <div class="actions">
            <a class="btn btn-primary" :href="withBase('/guide/getting-started')">Get started</a>
            <a class="btn btn-ghost" href="#tour" @click="play()">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M7 4.5v15l13-7.5z" />
              </svg>
              Watch the tour · 2 min
            </a>
            <a class="btn btn-text" href="https://github.com/studiometa/foehn-framework">View on GitHub</a>
          </div>
          <div class="install">
            <span class="p" aria-hidden="true">$</span>
            <code ref="cmd">{{ command }}</code>
            <button class="copy" type="button" :aria-label="copied ? 'Copied' : 'Copy the command'" @click="copy">
              <svg
                width="14"
                height="14"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
              >
                <rect x="9" y="9" width="12" height="12" rx="2" />
                <path d="M5 15V5a2 2 0 0 1 2-2h10" />
              </svg>
              {{ copied ? "Copied" : "Copy" }}
            </button>
          </div>
        </div>

        <div id="tour" class="hero-video">
          <div class="player">
            <video
              ref="video"
              controls
              preload="none"
              playsinline
              :poster="withBase('/foehn-tour-poster.jpg')"
              aria-label="A two-minute tour of Føhn"
            >
              <source :src="withBase('/foehn-tour.mp4')" type="video/mp4" />
            </video>
          </div>
          <div class="chapters" aria-label="Chapters of the video">
            <button v-for="c in chapters" :key="c.time" type="button" @click="play(c.time)">
              <b>{{ format(c.time) }}</b>{{ c.label }}
            </button>
          </div>
        </div>
      </div>
    </section>

    <section class="strip">
      <div class="wrap">
        <strong>Everything in the video runs on the demo site.</strong>
        <a class="url" href="https://foehn-demo.studiometa.dev" target="_blank" rel="noopener">
          foehn-demo.studiometa.dev ↗
        </a>
        <span>Read how it is built in <a :href="withBase('/guide/demo')">the demo guide</a>.</span>
      </div>
    </section>

    <section class="features">
      <div class="wrap">
        <div class="head">
          <div class="eyebrow">What you get</div>
          <h2>From the first class to the site in production</h2>
        </div>
        <div class="grid">
          <a v-for="f in features" :key="f.link" class="feat" :href="withBase(f.link)">
            <span class="ic" v-html="f.icon" />
            <h3>{{ f.title }}</h3>
            <p>{{ f.details }}</p>
            <span class="more">{{ f.more }} →</span>
          </a>
        </div>
      </div>
    </section>

    <section class="example">
      <div class="wrap">
        <div class="ex-text">
          <div class="eyebrow">Quick example</div>
          <h2>A post type, a block and a hook. Three classes.</h2>
          <p>
            Each class is in the <code>app/</code> directory of the theme. Føhn finds the attributes and registers each
            class with WordPress. You do not write <code>register_post_type()</code>,
            <code>register_block_type()</code> or <code>add_action()</code>.
          </p>
          <a :href="withBase('/guide/getting-started')">Read the getting started guide →</a>
        </div>
        <div class="code">
          <div class="tabs" role="tablist" aria-label="Example files">
            <button
              v-for="(t, i) in tabs"
              :id="`tab-${t.id}`"
              :key="t.id"
              ref="tabEls"
              role="tab"
              type="button"
              :aria-selected="tab === t.id"
              :aria-controls="`pane-${t.id}`"
              :tabindex="tab === t.id ? 0 : -1"
              @click="tab = t.id"
              @keydown="onTabKey($event, i)"
            >
              {{ t.label }}
            </button>
          </div>
          <!-- prettier-ignore -->
          <pre v-show="tab === 'event'" id="pane-event" role="tabpanel" aria-labelledby="tab-event"><span class="c">// app/Models/Event.php</span>
<span class="k">namespace</span> App\Models;

<span class="k">use</span> Studiometa\Foehn\Attributes\AsPostType;
<span class="k">use</span> Studiometa\Foehn\Models\Post;

<span class="a">#[AsPostType(</span>
<span class="a">    name: </span><span class="s">'event'</span><span class="a">,</span>
<span class="a">    singular: </span><span class="s">'Event'</span><span class="a">,</span>
<span class="a">    plural: </span><span class="s">'Events'</span><span class="a">,</span>
<span class="a">    hasArchive: </span><span class="k">true</span><span class="a">,</span>
<span class="a">)]</span>
<span class="k">final class</span> Event <span class="k">extends</span> Post {}</pre>
          <!-- prettier-ignore -->
          <pre v-show="tab === 'block'" id="pane-block" role="tabpanel" aria-labelledby="tab-block"><span class="c">// app/Blocks/UpcomingEventsBlock.php</span>
<span class="a">#[AsBlock(</span>
<span class="a">    name: </span><span class="s">'theme/upcoming-events'</span><span class="a">,</span>
<span class="a">    title: </span><span class="s">'Upcoming events'</span><span class="a">,</span>
<span class="a">    category: </span><span class="s">'widgets'</span><span class="a">,</span>
<span class="a">)]</span>
<span class="k">final readonly class</span> UpcomingEventsBlock <span class="k">implements</span> BlockInterface
{
    <span class="k">public function</span> __construct(
        <span class="k">private</span> ViewEngineInterface $view,
    ) {}

    <span class="k">public static function</span> attributes(): array
    {
        <span class="k">return</span> [<span class="s">'count'</span> =&gt; [<span class="s">'type'</span> =&gt; <span class="s">'number'</span>, <span class="s">'default'</span> =&gt; 3]];
    }

    <span class="k">public function</span> compose(array $attributes, string $content): array
    {
        <span class="k">return</span> [
            <span class="s">'events'</span> =&gt; Event::query()
                -&gt;limit($attributes[<span class="s">'count'</span>])
                -&gt;get(),
        ];
    }

    <span class="k">public function</span> render(array $attributes, string $content): string
    {
        <span class="k">return</span> $this-&gt;view-&gt;render(
            <span class="s">'blocks/upcoming-events'</span>,
            $this-&gt;compose($attributes, $content),
        );
    }
}</pre>
          <!-- prettier-ignore -->
          <pre v-show="tab === 'hooks'" id="pane-hooks" role="tabpanel" aria-labelledby="tab-hooks"><span class="c">// app/Hooks/ThemeHooks.php</span>
<span class="k">final class</span> ThemeHooks
{
    <span class="a">#[AsAction(</span><span class="s">'after_setup_theme'</span><span class="a">)]</span>
    <span class="k">public function</span> setupTheme(): void
    {
        add_theme_support(<span class="s">'post-thumbnails'</span>);
    }

    <span class="a">#[AsFilter(</span><span class="s">'excerpt_length'</span><span class="a">)]</span>
    <span class="k">public function</span> excerptLength(): int
    {
        <span class="k">return</span> 30;
    }
}</pre>
          <div class="foot">The block renders templates/blocks/upcoming-events.twig</div>
        </div>
      </div>
    </section>

    <section class="built">
      <div class="wrap">
        <div class="eyebrow">Built on, and inspired by</div>
        <div class="names">
          <a v-for="c in credits" :key="c.name" :href="c.href" target="_blank" rel="noopener">
            {{ c.name }}<small v-if="c.by">{{ c.by }}</small>
          </a>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.home {
  --bg: #ffffff;
  --bg-soft: #f6faf7;
  --fg: #1f2a24;
  --fg-2: #4b5a52;
  --line: #e2e8e4;
  --brand: #15803d;
  --brand-hover: #166534;
  --brand-soft: #ecfdf3;
  --hero-bg: #0b0f0d;
  --hero-glow: #12301f;
  --hero-fg: #e7efe9;
  --hero-dim: #b4c3ba;
  --hero-line: #2c3a33;
  --accent: #4ade80;
  --btn: #22c55e;
  --btn-fg: #052e16;
  --code-bg: #0f1512;
  --code-bar: #0b0f0d;
  --code-line: #1f2a25;
  --code-fg: #d7e2db;
  --mono: var(--vp-font-family-mono);

  background: var(--bg);
  color: var(--fg);
  font-size: 16px;
  line-height: 1.5;
}

.home a {
  color: var(--brand);
  text-decoration: none;
}

.home a:hover {
  color: var(--brand-hover);
}

.home a:focus-visible,
.home button:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.home code {
  font-family: var(--mono);
  font-size: 0.875em;
}

.wrap {
  max-width: 1200px;
  margin: 0 auto;
  padding-inline: 24px;
}

.eyebrow {
  font-size: 13px;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--brand);
}

h1,
h2,
h3 {
  margin: 0;
  border: 0;
  padding: 0;
  text-wrap: balance;
  letter-spacing: -0.02em;
}

/* Hero */
.hero {
  background: radial-gradient(ellipse 70% 60% at 70% 80%, var(--hero-glow) 0%, var(--hero-bg) 70%);
  color: var(--hero-fg);
}

.hero .wrap {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 56px;
  padding-block: 72px 88px;
}

.hero-text {
  flex: 1 1 420px;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 24px;
}

.home .badge {
  align-self: flex-start;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 6px 12px;
  border: 1px solid rgba(74, 222, 128, 0.25);
  border-radius: 999px;
  background: rgba(74, 222, 128, 0.1);
  color: #a7f3c0;
  font-size: 13px;
}

.home .badge:hover {
  color: #d1fae0;
}

.badge i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--accent);
}

.hero h1 {
  font-size: clamp(40px, 6vw, 64px);
  line-height: 1.04;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--hero-fg);
}

.hero h1 span {
  color: var(--accent);
}

.hero p {
  margin: 0;
  max-width: 34em;
  font-size: 19px;
  line-height: 1.55;
  color: var(--hero-dim);
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.home .btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 48px;
  padding: 0 20px;
  border: 1px solid transparent;
  border-radius: 10px;
  font-size: 15px;
  font-weight: 600;
  transition: background-color 0.15s, border-color 0.15s, color 0.15s;
}

.home .btn-primary {
  background: var(--btn);
  color: var(--btn-fg);
}

.home .btn-primary:hover {
  background: var(--accent);
  color: var(--btn-fg);
}

.home .btn-ghost {
  border-color: var(--hero-line);
  color: var(--hero-fg);
}

.home .btn-ghost:hover {
  border-color: var(--accent);
  color: var(--hero-fg);
}

.home .btn-text {
  padding: 0 12px;
  color: var(--hero-dim);
}

.home .btn-text:hover {
  color: var(--hero-fg);
}

.install {
  display: flex;
  align-items: center;
  gap: 12px;
  max-width: 520px;
  padding: 8px 8px 8px 14px;
  border: 1px solid #1f2a25;
  border-radius: 10px;
  background: #111714;
  font-family: var(--mono);
  font-size: 14px;
}

.install .p {
  color: var(--accent);
}

.home .install code {
  flex: 1 1 auto;
  min-width: 0;
  overflow-x: auto;
  white-space: nowrap;
  font-size: 14px;
  color: var(--hero-fg);
  scrollbar-width: none;
}

.copy {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 10px;
  border: 1px solid var(--hero-line);
  border-radius: 6px;
  color: var(--hero-dim);
  font-size: 12px;
  font-weight: 500;
}

.copy:hover {
  border-color: var(--accent);
  color: var(--hero-fg);
}

.hero-video {
  flex: 1 1 520px;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 12px;
  scroll-margin-top: calc(var(--vp-nav-height) + 24px);
}

.player {
  position: relative;
  width: 100%;
  aspect-ratio: 16 / 9;
  overflow: hidden;
  border: 1px solid #24302a;
  border-radius: 14px;
  background: #000;
  box-shadow: 0 30px 80px rgba(0, 0, 0, 0.5), 0 0 0 6px rgba(74, 222, 128, 0.05);
}

.player video {
  position: absolute;
  inset: 0;
  display: block;
  width: 100%;
  height: 100%;
}

.chapters {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 8px;
}

.chapters button {
  display: inline-flex;
  gap: 6px;
  padding: 4px 10px;
  border: 1px solid var(--hero-line);
  border-radius: 999px;
  color: var(--hero-dim);
  font-size: 13px;
  font-weight: 500;
  line-height: 1.5;
}

.chapters button:hover {
  border-color: var(--accent);
  color: var(--hero-fg);
}

.chapters b {
  font-family: var(--mono);
  font-weight: 400;
  font-variant-numeric: tabular-nums;
  color: var(--accent);
}

/* Demo strip */
.strip {
  border-bottom: 1px solid var(--line);
  background: var(--bg-soft);
}

.strip .wrap {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 28px;
  padding-block: 20px;
  font-size: 15px;
}

.strip strong {
  font-weight: 600;
}

.strip span {
  color: var(--fg-2);
}

.strip .url {
  font-family: var(--mono);
  font-size: 14px;
}

/* Features */
.features .wrap {
  display: flex;
  flex-direction: column;
  gap: 40px;
  padding-block: 88px 72px;
}

.head {
  display: flex;
  flex-direction: column;
  gap: 12px;
  max-width: 680px;
}

.head h2 {
  font-size: clamp(30px, 4vw, 40px);
  line-height: 1.1;
  font-weight: 800;
  color: var(--fg);
}

.grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: 20px;
}

.home .feat {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 24px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: var(--bg);
  color: inherit;
  transition: border-color 0.15s;
}

.home .feat:hover {
  border-color: var(--brand);
  color: inherit;
}

.feat .ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  margin-bottom: 4px;
  border-radius: 10px;
  background: var(--brand-soft);
  color: var(--brand);
}

.feat h3 {
  font-size: 18px;
  font-weight: 700;
  line-height: 1.4;
  color: var(--fg);
}

.feat p {
  flex: 1;
  margin: 0;
  font-size: 15px;
  line-height: 1.55;
  color: var(--fg-2);
}

.feat .more {
  font-size: 14px;
  font-weight: 600;
  color: var(--brand);
}

/* Example */
.example {
  border-block: 1px solid var(--line);
  background: var(--bg-soft);
}

.example .wrap {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 48px;
  padding-block: 72px;
}

.ex-text {
  flex: 1 1 320px;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.ex-text h2 {
  font-size: clamp(28px, 3.5vw, 36px);
  line-height: 1.12;
  font-weight: 800;
  color: var(--fg);
}

.ex-text p {
  margin: 0;
  line-height: 1.6;
  color: var(--fg-2);
}

.ex-text a {
  font-weight: 600;
}

.code {
  flex: 1.6 1 560px;
  min-width: 0;
  overflow: hidden;
  border: 1px solid var(--code-line);
  border-radius: 14px;
  background: var(--code-bg);
}

.tabs {
  display: flex;
  overflow-x: auto;
  border-bottom: 1px solid var(--code-line);
  background: var(--code-bar);
}

.tabs button {
  flex: none;
  min-height: 44px;
  padding: 0 18px;
  border-bottom: 2px solid transparent;
  font-family: var(--mono);
  font-size: 13px;
  color: #8a9b91;
}

.tabs button[aria-selected="true"] {
  border-bottom-color: var(--accent);
  color: var(--hero-fg);
}

.tabs button:hover {
  color: var(--hero-fg);
}

.code pre {
  min-height: 360px;
  margin: 0;
  padding: 20px 24px;
  overflow-x: auto;
  font-family: var(--mono);
  font-size: 13px;
  line-height: 1.65;
  white-space: pre;
  color: var(--code-fg);
}

.code .k {
  color: #c4b5fd;
}

.code .a {
  color: #4ade80;
}

.code .c {
  color: #6b7f73;
}

.code .s {
  color: #fcd34d;
}

.code .foot {
  padding: 10px 24px;
  border-top: 1px solid var(--code-line);
  font-family: var(--mono);
  font-size: 12px;
  color: #8a9b91;
}

/* Built on */
.built .wrap {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 20px;
  padding-block: 64px;
  text-align: center;
}

.built .eyebrow {
  color: var(--fg-2);
}

.names {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 10px 32px;
  font-size: 20px;
  font-weight: 700;
}

.home .names a {
  color: var(--fg);
}

.home .names a:hover {
  color: var(--brand);
}

.names small {
  display: block;
  font-size: 12px;
  font-weight: 500;
  color: var(--fg-2);
}

@media (prefers-reduced-motion: reduce) {
  .home * {
    transition: none !important;
  }
}
</style>

<style>
/* The dark mode class is on <html>, outside the component, so this block is not scoped. */
.dark .home {
  --bg: #111513;
  --bg-soft: #161b18;
  --fg: #e7efe9;
  --fg-2: #9fb0a6;
  --line: #26302b;
  --brand: #4ade80;
  --brand-hover: #86efac;
  --brand-soft: #14281c;
}

/* The page ends with the credits, so the home layout needs no bottom margin. */
.VPHome:has(.home) {
  margin-bottom: 0 !important;
}
</style>
