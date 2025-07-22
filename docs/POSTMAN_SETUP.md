# Postman Collection Setup Guide

## Overview
This guide will help you set up and use the DropHero API Postman collection for testing all API endpoints.

## Files Included
- `DropHero_API_Collection.json` - Complete Postman collection with all endpoints
- `DropHero_API_Environment.json` - Environment variables for different deployment stages

## Import Instructions

### 1. Import Collection
1. Open Postman
2. Click **Import** button (top left)
3. Select **Upload Files**
4. Choose `storage/postman/DropHero_API_Collection.json`
5. Click **Import**

### 2. Import Environment
1. Click **Import** button again
2. Select **Upload Files**
3. Choose `storage/postman/DropHero_API_Environment.json`
4. Click **Import**

### 3. Select Environment
1. In the top-right corner, click the environment dropdown
2. Select **"DropHero API Environment"**
3. Verify the environment is active

## Environment Variables

### Automatic Variables
These are set automatically by the collection:
- `auth_token` - Authentication token (set after login)
- `workflow_id` - Workflow ID (set after creating workflow)
- `collected_data_id` - Collected data ID (set after creating data)
- `payment_id` - Payment ID (set after payment creation)
- `subscription_id` - Subscription ID (set after subscription creation)

### Manual Variables
You need to set these manually:
- `base_url` - Your API base URL
  - **Local**: `http://localhost:8000`
  - **Staging**: `https://staging-api.drophero.com`
  - **Production**: `https://api.drophero.com`

## Usage Workflow

### 1. Authentication Flow
```
1. Register User → Creates account and returns token
2. Login User → Returns authentication token
3. Get User Profile → Verifies authentication
```

### 2. OAuth Flow
```
1. Google/Facebook/Shopify OAuth Redirect → Initiates OAuth
2. OAuth Callback → Completes OAuth with authorization code
```

### 3. Business Logic Flow
```
1. Create Workflow → Creates new workflow (saves workflow_id)
2. Create/Bulk Create Collected Data → Adds data to workflow
3. Get Statistics → Views workflow analytics
4. Update Workflow → Marks workflow as complete
```

### 4. Payment Flow
```
1. Create Payment → Initiates payment
2. Paddle Webhook → Simulates payment completion
3. Get Payment History → Views payment records
```

## Collection Structure

### 📁 Authentication
- Register User
- Login User (auto-saves token)
- Get User Profile
- Refresh Token (auto-saves new token)
- Logout User
- Forgot Password
- Reset Password

### 📁 OAuth
- Google OAuth Redirect
- Google OAuth Callback
- Facebook OAuth Redirect
- Facebook OAuth Callback
- Shopify OAuth Redirect
- Shopify OAuth Callback

### 📁 Workflows
- Get All Workflows
- Create Workflow (auto-saves workflow_id)
- Get Workflow by ID
- Update Workflow
- Delete Workflow

### 📁 Collected Data
- Get All Collected Data
- Create Collected Data
- Bulk Create Collected Data
- Get Collected Data by ID
- Update Collected Data
- Delete Collected Data
- Get Statistics

### 📁 Payments
- Get Payment History
- Create Payment
- Get Payment by ID

### 📁 Subscriptions
- Get User Subscriptions
- Create Subscription
- Get Subscription by ID
- Cancel Subscription

### 📁 Webhooks
- Paddle Webhook (simulate payment events)
- N8N Webhook (simulate workflow completion)

## Testing Workflow

### Quick Start Test
1. **Register** a new user
2. **Login** with the user credentials
3. **Create** a workflow
4. **Add** collected data to the workflow
5. **Get** statistics to verify data

### Full Feature Test
1. Complete authentication flow
2. Test OAuth integrations
3. Create and manage workflows
4. Test payment integration
5. Test webhook endpoints

## Authentication

### Bearer Token
Most endpoints require authentication. The collection automatically:
1. Saves the token when you login
2. Uses the token in subsequent requests
3. Updates the token when refreshed

### Manual Token Setup
If needed, set the token manually:
1. Click on the environment
2. Find `auth_token` variable
3. Set the **Current Value** to your token

## Environment Switching

### Local Development
```json
{
  "base_url": "http://localhost:8000"
}
```

### Staging
```json
{
  "base_url": "https://staging-api.drophero.com"
}
```

### Production
```json
{
  "base_url": "https://api.drophero.com"
}
```

## Response Format

All endpoints follow the consistent response structure:

### Success Response
```json
{
  "success": true,
  "message": "Operation completed successfully",
  "data": { /* response data */ },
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
  "errors": { /* validation errors */ },
  "meta": {
    "timestamp": "2024-01-15T10:30:00Z",
    "version": "1.0"
  }
}
```

## Pre-request Scripts

The collection includes automatic token management:
- Login requests save the token to environment
- Authenticated requests use the saved token
- Refresh requests update the token

## Test Scripts

Many requests include test scripts that:
- Validate response format
- Save important IDs to environment
- Check status codes
- Log important information

## Troubleshooting

### Common Issues

**1. "Unauthorized" Error**
- Ensure you're logged in
- Check if token is saved in environment
- Try refreshing the token

**2. "Not Found" Error**
- Verify the base_url is correct
- Check if Laravel server is running
- Ensure routes are properly defined

**3. "Validation Error"**
- Check request body format
- Verify required fields are included
- Review API documentation

**4. Environment Variables Not Working**
- Ensure environment is selected
- Check variable names match exactly
- Verify current values are set

### Debug Tips
1. Check the **Console** tab for logs
2. Review **Test Results** for script output
3. Verify **Environment** variables are set
4. Check **Request** headers and body

## Support

For issues with the collection:
1. Check this documentation
2. Review the API documentation
3. Check Laravel logs for server errors
4. Contact the development team 