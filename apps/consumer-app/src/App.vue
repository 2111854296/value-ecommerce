<script>
export default {
  onLaunch() {
    // B17 宿主挂在 AppPageLayout；此处仅占位生命周期，不伪造业务成功
  },
}
</script>

<style>
@import './styles/app-tokens.css';

page {
  --brand: var(--app-brand);
  --surface: var(--app-surface);
  --background: var(--app-bg);
  --ink: var(--app-text);
  --secondary: var(--app-muted);
  color: var(--ink);
  background: var(--background);
  font-family: system-ui, -apple-system, "PingFang SC", "Microsoft YaHei", sans-serif;
}

button, uni-button {
  padding: 0;
  margin: 0;
  border-radius: 0;
  line-height: inherit;
  font-size: inherit;
  color: inherit;
  background: transparent;
}

button::after, uni-button::after { border: 0; }
button:focus-visible, uni-button:focus-visible, input:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: -3px;
}
</style>
