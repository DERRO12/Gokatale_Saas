@include('site.blog._style')
<style>
.gk-post-card .gk-lesson-img{position:relative;padding:0}
.gk-lesson-img span{position:absolute;right:10px;bottom:10px;background:rgba(0,0,0,.78);color:#fff;font-size:13px;font-weight:600;border-radius:6px;padding:2px 7px}
.gk-video{position:relative;aspect-ratio:16/9;max-width:960px;margin:0 auto;background:#0b1f16;border-radius:16px;overflow:hidden}
.gk-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.gk-watch{padding:22px 0 8px}
.gk-watch h1{font-size:clamp(24px,3.4vw,34px);line-height:1.2;margin:8px 0 16px;color:#10251a}
.gk-watch .gk-wrap{display:block;max-width:1000px}
.gk-watch .gk-crumbs,.gk-watch .gk-crumbs a{color:#4b5a52}
.gk-chapters{list-style:none;padding:0;margin:0}
.gk-chapters a{display:flex;gap:14px;padding:8px 0;text-decoration:none}
.gk-chapters b{min-width:42px;font-variant-numeric:tabular-nums}
</style>
