<template>
  <LegalDocumentPage
    doc-type="agreement"
    asset-dir="agreement"
    fallback-title="用户协议"
    fallback-path="/pages/account/index"
  />
</template>

<script setup>
import LegalDocumentPage from '../../components/LegalDocumentPage.vue'
</script>
