# API Response Structure Documentation

## Overview
All API endpoints follow a consistent response structure to ensure uniformity across the application.

## Response Format

### Success Response
```json
{
  "success": true,
  "message": "Operation completed successfully",
  "data": {
    // Your actual data here
  },
  "meta": {
    "timestamp": "2024-01-15T10:30:00Z",
    "version": "1.0"
  }
}
```

### Error Response
```json
{
  "success": false,
  "message": "Error description",
  "errors": {
    "field_name": ["Specific error message"]
  },
  "meta": {
    "timestamp": "2024-01-15T10:30:00Z",
    "version": "1.0"
  }
}
```

### Paginated Response
```json
{
  "success": true,
  "message": "Data retrieved successfully",
  "data": [
    // Array of items
  ],
  "pagination": {
    "current_page": 1,
    "per_page": 10,
    "total": 100,
    "last_page": 10,
    "from": 1,
    "to": 10,
    "has_more_pages": true
  },
  "meta": {
    "timestamp": "2024-01-15T10:30:00Z",
    "version": "1.0"
  }
}
```

## HTTP Status Codes

- **200** - Success
- **201** - Created
- **204** - No Content
- **400** - Bad Request
- **401** - Unauthorized
- **403** - Forbidden
- **404** - Not Found
- **422** - Validation Error
- **500** - Server Error

## Authentication

All protected endpoints require a Bearer token in the Authorization header:
```
Authorization: Bearer YOUR_TOKEN_HERE
```

## Available Endpoints

### Authentication
- `POST /api/auth/register` - Register new user
- `POST /api/auth/login` - Login user
- `POST /api/auth/logout` - Logout user
- `GET /api/auth/me` - Get current user profile
- `POST /api/auth/refresh` - Refresh token
- `POST /api/auth/forgot-password` - Request password reset
- `POST /api/auth/reset-password` - Reset password

### OAuth
- `GET /api/auth/google` - Google OAuth initiation
- `GET /api/auth/google/callback` - Google OAuth callback
- `GET /api/auth/facebook` - Facebook OAuth initiation
- `GET /api/auth/facebook/callback` - Facebook OAuth callback
- `GET /api/auth/shopify` - Shopify OAuth initiation
- `GET /api/auth/shopify/callback` - Shopify OAuth callback

### Workflows
- `GET /api/workflows` - Get user workflows
- `POST /api/workflows` - Create workflow
- `GET /api/workflows/{id}` - Get specific workflow
- `PUT /api/workflows/{id}` - Update workflow
- `DELETE /api/workflows/{id}` - Delete workflow

### Collected Data
- `GET /api/collected-data` - Get collected data
- `POST /api/collected-data` - Create collected data
- `POST /api/collected-data/bulk` - Bulk create collected data
- `GET /api/collected-data/{id}` - Get specific collected data
- `PUT /api/collected-data/{id}` - Update collected data
- `DELETE /api/collected-data/{id}` - Delete collected data
- `GET /api/collected-data/stats` - Get statistics

### Payments
- `GET /api/payments` - Get payment history
- `POST /api/payments` - Create payment
- `GET /api/payments/{id}` - Get specific payment

### Subscriptions
- `GET /api/subscriptions` - Get user subscriptions
- `POST /api/subscriptions` - Create subscription
- `GET /api/subscriptions/{id}` - Get specific subscription
- `DELETE /api/subscriptions/{id}` - Cancel subscription

### Webhooks
- `POST /api/webhooks/paddle` - Paddle webhook handler
- `POST /api/webhooks/n8n` - N8N webhook handler

## Usage Examples

### Register User
```bash
curl -X POST /api/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password123",
    "password_confirmation": "password123"
  }'
```

### Login User
```bash
curl -X POST /api/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "john@example.com",
    "password": "password123"
  }'
```

### Get User Profile (Authenticated)
```bash
curl -X GET /api/auth/me \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

### Create Workflow
```bash
curl -X POST /api/workflows \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Content-Type: application/json" \
  -d '{
    "type": "content_generation",
    "language": "en",
    "source_url": "https://example.com"
  }'
```

## Error Handling

All errors follow the same structure:
```json
{
  "success": false,
  "message": "Error description",
  "errors": {
    "field_name": ["Specific error message"]
  },
  "meta": {
    "timestamp": "2024-01-15T10:30:00Z",
    "version": "1.0"
  }
}
```

Common error scenarios:
- **Validation errors** (422) - Form validation failed
- **Authentication errors** (401) - Invalid or missing token
- **Authorization errors** (403) - Insufficient permissions
- **Not found errors** (404) - Resource doesn't exist
- **Server errors** (500) - Internal server error 