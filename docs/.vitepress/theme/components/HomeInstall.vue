<script setup lang="ts">
import { ref } from "vue";

const command = "composer create-project studiometa/foehn-starter my-site";
const copied = ref(false);
const code = ref<HTMLElement | null>(null);

async function copy() {
  try {
    await navigator.clipboard.writeText(command);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1600);
  } catch {
    // Without clipboard access, select the command so the reader can copy it.
    const selection = window.getSelection();
    if (code.value && selection) {
      const range = document.createRange();
      range.selectNodeContents(code.value);
      selection.removeAllRanges();
      selection.addRange(range);
    }
  }
}
</script>

<template>
  <div class="home-install">
    <span class="home-install-prompt" aria-hidden="true">$</span>
    <code ref="code">{{ command }}</code>
    <button type="button" :aria-label="copied ? 'Copied' : 'Copy the command'" @click="copy">
      {{ copied ? "Copied" : "Copy" }}
    </button>
  </div>
</template>

<style scoped>
.home-install {
  display: flex;
  align-items: center;
  gap: 12px;
  max-width: 560px;
  margin-top: 24px;
  padding: 6px 6px 6px 14px;
  border: 1px solid var(--vp-c-divider);
  border-radius: 10px;
  background: var(--vp-c-bg-soft);
  font-family: var(--vp-font-family-mono);
  font-size: 14px;
}

.home-install-prompt {
  color: var(--vp-c-brand-1);
}

.home-install code {
  flex: 1 1 auto;
  min-width: 0;
  overflow-x: auto;
  white-space: nowrap;
  background: none;
  padding: 0;
  color: var(--vp-c-text-1);
  scrollbar-width: none;
}

.home-install button {
  flex: none;
  height: 32px;
  padding: 0 12px;
  border: 1px solid var(--vp-c-divider);
  border-radius: 6px;
  color: var(--vp-c-text-2);
  font-family: var(--vp-font-family-base);
  font-size: 12px;
  font-weight: 500;
  transition: color 0.2s, border-color 0.2s;
}

.home-install button:hover {
  border-color: var(--vp-c-brand-1);
  color: var(--vp-c-text-1);
}
</style>
