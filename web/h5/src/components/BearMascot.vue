<template>
  <!--
    小易 · 形象组件
    素材来自学校提供的「圣诞元旦熊」素材包（PNG 已带透明通道，只做了边缘白边清理和量化压缩）。
    按 variant 各用一张图，让每个场景的表情都对得上：
      hero  - 圣诞帽举手笑（登录页主形象）
      empty - 揉眼睛 / 闭眼微笑（空状态，别太热闹）
      cheer - 甩金星（投稿成功）
      gift  - 抱礼物（引导、提示）
      head  - 只有头，戴圣诞帽（卡片图标 / 水印）
      logo  - 品牌头像：光头的招牌表情（浏览器图标、站点标识）

    size   : 图片宽度（px）
    float  : 上下浮动动画
    halo   : 深色背景上加白色柔光，保证轮廓清晰
  -->
  <span class="bear" :class="{ float, dim: variant === 'empty' }">
    <img
      :src="ART[variant]?.src || ART.hero.src"
      :width="size"
      :height="imgHeight"
      alt="小易"
      :style="halo ? haloStyle : null"
      draggable="false"
    />
  </span>
</template>

<script setup>
import { computed } from 'vue'
import heroSrc from '../assets/bear-hero.png'
import emptySrc from '../assets/bear-empty.png'
import cheerSrc from '../assets/bear-cheer.png'
import giftSrc from '../assets/bear-gift.png'
import headSrc from '../assets/bear-head.png'
import logoSrc from '../assets/bear-logo.png'

const props = defineProps({
  size: { type: [Number, String], default: 120 },
  variant: { type: String, default: 'hero' },
  float: { type: Boolean, default: false },
  halo: { type: Boolean, default: false },
})

// 各图的原始尺寸，用来按宽度算高度，避免布局跳动
const ART = {
  hero: { src: heroSrc, w: 258, h: 369 },
  empty: { src: emptySrc, w: 249, h: 323 },
  cheer: { src: cheerSrc, w: 317, h: 334 },
  gift: { src: giftSrc, w: 240, h: 347 },
  head: { src: headSrc, w: 258, h: 232 },
  logo: { src: logoSrc, w: 180, h: 142 },
}

const imgHeight = computed(() => {
  const art = ART[props.variant] || ART.hero
  return Math.round((Number(props.size) * art.h) / art.w)
})

// 描边是深棕，贴在蓝色主视觉上本来就有对比；再加一层浅白柔光把轮廓和背景拉开
const haloStyle = {
  filter: 'drop-shadow(0 0 2px rgba(255,255,255,0.85)) drop-shadow(0 3px 12px rgba(8,70,110,0.26))',
}
</script>

<style scoped>
.bear {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  position: relative;
  line-height: 0;
}

.bear img {
  display: block;
  user-select: none;
  -webkit-user-drag: none;
}

/* 空状态不要那么抢眼 */
.bear.dim img { opacity: 0.95; }

.bear.float { animation: bear-float 4.2s ease-in-out infinite; }

@keyframes bear-float {
  0%, 100% { transform: translateY(0); }
  50%      { transform: translateY(-8px); }
}

@media (prefers-reduced-motion: reduce) {
  .bear.float { animation: none; }
}
</style>
