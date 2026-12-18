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

  return consumerApi.orders.action(id, action)
}