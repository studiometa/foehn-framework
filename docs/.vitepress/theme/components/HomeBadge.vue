<script setup lang="ts">
import { withBase } from "vitepress";
</script>

<template>
  <a class="home-badge" :href="withBase('/guide/translate')">
    <span class="home-badge-dot" aria-hidden="true" />
    New: translate a whole site on the server
  </a>
</template>

<style scoped>
.home-badge {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 20px;
  padding: 4px 12px;
  border: 1px solid var(--vp-c-brand-soft);
  border-radius: 999px;
  background: var(--vp-c-brand-soft);
  color: var(--vp-c-brand-1);
  font-size: 13px;
  font-weight: 500;
  line-height: 24px;
  text-decoration: none;
  transition: border-color 0.2s;
}

.home-badge:hover {
  border-color: var(--vp-c-brand-1);
}

.home-badge-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--vp-c-brand-2);
}
</style>
