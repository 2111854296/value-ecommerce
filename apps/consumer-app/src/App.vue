<script>
import { getConsumerToken, setConsumerToken } from './api/client.js'

export default {
  onLaunch() {
    // 客户演示：线上静态站 PHP API 未部署时，预置演示会话，便于地址/安全等页直接有数据。
    // 真实 API 上线后若会话无效会 401 清凭据并要求正式登录，不伪造成功。
    try {
      if (!getConsumerToken()) setConsumerToken('a'.repeat(64))
    } catch {
      /* ignore storage failures */
    }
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
