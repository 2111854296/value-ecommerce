import { consumerApi } from '../api/consumer.js'
import { hasRealConsumerApi } from './consumer-api-mode.js'

/**
 * Order list/detail actions: real API uses POST /confirm-receipt (OpenAPI);
 * local UI preview still uses POST /orders/{id}/actions/{actionId}.
 */
export async function executeOrderAction(orderId, actionId) {
  const id = String(orderId || '').trim()
  const action = String(actionId || '').trim()
  if (!id || !action) {
    throw new Error('无效操作')
  }

  if (action === 'confirm_receipt' && hasRealConsumerApi()) {
    const data = await consumerApi.orders.confirmReceipt(id)
    const replayed = data?.replayed === true
    return {
      confirmed: true,
      order_id: data?.order_id || id,
      order_status: data?.order_status,
      message: replayed ? '已确认收货（重复提交）' : '已确认收货',
    }
  }

  if ((action === 'apply_invoice' || action === 'invoice') && hasRealConsumerApi()) {
    const data = await consumerApi.orders.submitInvoiceRequest(id, {
      idempotency_key: `ui-invoice-${Date.now()}`,
      invoice_kind: 'electronic',
      header_kind: 'personal',
      header_name: '本人',
    })
    const record = data?.record || data
    return {
      confirmed: true,
      invoice_id: record?.id,
      state: record?.state,
      message: record?.state === 'draft' ? '发票申请已提交（草稿）' : '发票申请已受理',
    }
  }

  return consumerApi.orders.action(id, action)
}