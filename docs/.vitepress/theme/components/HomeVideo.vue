<script setup lang="ts">
import { ref } from "vue";
import { withBase } from "vitepress";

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

function seek(time: number) {
  if (!video.value) return;
  video.value.currentTime = time;
  video.value.play().catch(() => {});
}
</script>

<template>
  <div class="home-video" id="tour">
    <div class="home-video-player">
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
    <div class="home-video-chapters" aria-label="Chapters of the video">
      <button v-for="c in chapters" :key="c.time" type="button" @click="seek(c.time)">
        <b>{{ format(c.time) }}</b>{{ c.label }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.home-video {
  display: flex;
  flex-direction: column;
  gap: 12px;
  width: 100%;
  max-width: 640px;
  margin: 0 auto;
}

.home-video-player {
  position: relative;
  aspect-ratio: 16 / 9;
  overflow: hidden;
  border: 1px solid var(--vp-c-divider);
  border-radius: 14px;
  background: #0b0f0d;
  box-shadow: 0 24px 64px rgba(0, 0, 0, 0.25), 0 0 0 6px var(--vp-c-brand-soft);
}

.home-video-player video {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}

.home-video-chapters {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 8px;
}

.home-video-chapters button {
  display: inline-flex;
  gap: 6px;
  padding: 2px 10px;
  border: 1px solid var(--vp-c-divider);
  border-radius: 999px;
  color: var(--vp-c-text-2);
  font-size: 13px;
  font-weight: 500;
  line-height: 22px;
  transition: color 0.2s, border-color 0.2s;
}

.home-video-chapters button:hover {
  border-color: var(--vp-c-brand-1);
  color: var(--vp-c-text-1);
}

.home-video-chapters b {
  font-family: var(--vp-font-family-mono);
  font-weight: 400;
  color: var(--vp-c-brand-1);
  font-variant-numeric: tabular-nums;
}
</style>
