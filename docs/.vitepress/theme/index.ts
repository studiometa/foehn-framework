import { h } from "vue";
import DefaultTheme from "vitepress/theme";
import type { Theme } from "vitepress";
import HomeBadge from "./components/HomeBadge.vue";
import HomeInstall from "./components/HomeInstall.vue";
import HomeVideo from "./components/HomeVideo.vue";
import HomeDemo from "./components/HomeDemo.vue";
import "./custom.css";

export default {
  extends: DefaultTheme,
  Layout: () =>
    h(DefaultTheme.Layout, null, {
      "home-hero-info-before": () => h(HomeBadge),
      "home-hero-actions-after": () => h(HomeInstall),
      "home-hero-image": () => h(HomeVideo),
      "home-features-before": () => h(HomeDemo),
    }),
} satisfies Theme;
