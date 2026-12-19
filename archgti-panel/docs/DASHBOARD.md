# Dashboard reporting contract

The revenue and period order cards use the native WooCommerce Analytics revenue stats endpoint. Net revenue, refunds, configured status exclusions and the selected date column come from Analytics without a second aggregation. Reporting dates are local store dates; intervals span at most 93 days. Data synchronization remains owned by WooCommerce; an unavailable native report produces an explicit error.

The dashboard separately identifies current operational queues, independent of reporting dates. These counts use WooCommerce order and stock APIs and include products and variations under the native stock report definitions. An in-processing order is not asserted to have shipped. Pending payment is the exact native pending status; on-hold remains a distinct status.

Revenue and period order cards navigate to the corresponding native Analytics views with the date range. Current status and stock cards link to native filtered lists. Recent order summaries require edit_shop_orders and object permission; dashboard-only report access does not reveal customer names or addresses.

Analytics owns its reporting cache. Operational counts use a private user-specific transient lasting 45 seconds, keyed by an invalidation epoch changed on order, refund, analytics synchronization and product/stock events. No private REST response is publicly cacheable. Recent orders are bounded at six and loaded fresh. Requests are manual or filter-triggered, cancellable and do not poll.

Synthetic verification includes a partial refund without gateway calls, native report parity, role denial, nonce denial, malformed dates, period limits and native stock cache invalidation. The staging safety harness intercepts mail and blocks external HTTP; it is not part of the distributable plugin.
