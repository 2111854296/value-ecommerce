<script>
export default {}
</script>

<style>
page {
  --brand: #c5221f;
  --surface: #fff;
  --background: #f7f6f5;
  --ink: #222;
  --secondary: #595959;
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
