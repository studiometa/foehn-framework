<script setup lang="ts">
import { withBase } from "vitepress";
</script>

<template>
  <div class="home-demo">
    <div class="home-demo-inner">
      <strong>Everything in the video runs on the demo site.</strong>
      <a class="home-demo-url" href="https://foehn-demo.ikko.dev" target="_blank" rel="noopener">foehn-demo.ikko.dev ↗</a>
      <span>Read how it is built in <a :href="withBase('/guide/demo')">the demo guide</a>.</span>
    </div>
  </div>
</template>

<style scoped>
.home-demo {
  margin-bottom: 48px;
  padding: 20px 24px;
  border-block: 1px solid var(--vp-c-divider);
  background: var(--vp-c-bg-soft);
}

@media (min-width: 640px) {
  .home-demo {
    padding-inline: 48px;
  }
}

@media (min-width: 960px) {
  .home-demo {
    padding-inline: 64px;
  }
}

.home-demo-inner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 28px;
  max-width: 1152px;
  margin: 0 auto;
  font-size: 15px;
}

.home-demo span {
  color: var(--vp-c-text-2);
}

.home-demo a {
  color: var(--vp-c-brand-1);
  font-weight: 500;
}

.home-demo-url {
  font-family: var(--vp-font-family-mono);
  font-size: 14px;
}
</style>
