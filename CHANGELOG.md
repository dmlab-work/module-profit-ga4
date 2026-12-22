# Changelog

## 0.0.1
- Adds the profit of an order to Google Analytics 4 as the event `order_profit`, from the server through the Measurement Protocol. Revenue and purchases do not change.
- After refunds and cancellations sends the difference as `order_profit_change`, up to 90 days after the order.
- Joins the session of the order through the cookies of the Google tag.
- Never sends orders of visitors who refused; sends no email, phone or IP address.
- Settings per website, encrypted API secret, EU collection, test mode and connection test with Google's validation server.
