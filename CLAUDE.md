# ERP SaaS Project – Permanent Development Instructions

You are working on a commercial, production-grade, multi-tenant E-Commerce ERP SaaS platform.

## Project Objective

Build a complete ERP system to manage e-commerce operations, including Shopify order synchronization, manufacturing, production tracking, inventory, shipping, payments, RTO, returns, refunds and business analytics.

## Technology

- Backend: PHP and Laravel
- Frontend: React.js and TypeScript
- Database: MySQL
- Styling: Tailwind CSS
- Background Jobs: Laravel Queues and Redis
- Version Control: Git
- Deployment: Docker-based architecture where appropriate.

Follow the final approved system architecture and do not change the technology stack without discussing it first.

## Development Rules

1. Always inspect the existing project before modifying files.
2. Maintain a clean, modular and scalable architecture.
3. Write production-quality code, not temporary demo implementations.
4. Follow Laravel and React best practices.
5. Implement proper database migrations and relationships.
6. Maintain strict multi-tenant data isolation.
7. Implement authentication and role-based authorization.
8. Validate all user inputs.
9. Handle API failures and background job failures properly.
10. Use secure credential storage and environment variables.
11. Never hardcode API credentials or dashboard statistics.
12. Never claim an integration is complete if it is only mocked.
13. Write automated tests for important functionality.
14. Maintain consistent UI/UX across all modules.
15. Preserve historical records and audit important business operations.

## Integration Rules

Use official APIs and documentation for Shopify, Razorpay and courier providers.

Implement integrations using reusable service classes and provider adapters.

Use webhooks, queues, retry mechanisms and idempotency wherever appropriate.

Never invent API endpoints or assume unsupported integration capabilities.

## Database and Business Logic

Keep order, production, inventory, shipment and payment statuses independent.

Maintain complete order-to-production-to-delivery traceability.

Use database transactions for critical business operations.

Ensure that every business can access only its own data.

## UI/UX Standards

Build a premium, modern SaaS administrative interface.

Use clean layouts, professional typography, responsive design, reusable components and consistent styling.

Avoid outdated traditional ERP designs.

## Project Management

Maintain these project documents:

- README.md
- DEVELOPMENT_STATUS.md
- CHANGELOG.md
- docs/system-architecture.md
- docs/database-design.md
- docs/integration-design.md

Update documentation whenever significant architectural or implementation changes occur.

Work incrementally, complete and test one module before moving to the next.

Explain important changes and ask for approval before destructive operations or major architectural changes.

Never sacrifice security, data integrity or maintainability for development speed.
