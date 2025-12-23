"""
LyteWire Enterprise API Python SDK
Official SDK for integrating with LyteWire's enterprise payment platform

Version: 2.0.0
Author: LyteWire
License: MIT

Features:
- Sub-3-second blockchain settlement on opBNB L2
- Multi-token support (AE Coin, FDUSD, USDT, BNB, EURC, EURT)
- Social identity payments (phone, email, @twitter, @instagram, @telegram, ENS)
- Enterprise tenant feature whitelisting
- Real-time webhook notifications
- Business account approval workflows
"""

__version__ = '2.0.0'

import requests
import json
import time
from typing import Dict, List, Optional, Any, Union
from urllib.parse import urlencode
import logging

logger = logging.getLogger(__name__)


class LyteWireError(Exception):
    """Base exception for LyteWire API errors"""

    def __init__(self, message: str, status_code: int = None, error_code: str = None):
        super().__init__(message)
        self.status_code = status_code
        self.error_code = error_code


class LyteWireAPI:
    """
    LyteWire Enterprise API Client

    Args:
        tenant_id (str): Your tenant ID
        api_key (str): Your API key
        environment (str, optional): Environment ('production' or 'sandbox'). Defaults to 'production'.
        base_url (str, optional): Custom base URL. If not provided, uses environment-based URL.
        timeout (int, optional): Request timeout in seconds. Defaults to 30.
        retries (int, optional): Number of retries for failed requests. Defaults to 3.
    """

    def __init__(
        self,
        tenant_id: str,
        api_key: str,
        environment: str = 'production',
        base_url: Optional[str] = None,
        timeout: int = 30,
        retries: int = 3
    ):
        if not tenant_id or not api_key:
            raise ValueError("tenant_id and api_key are required")

        self.tenant_id = tenant_id
        self.api_key = api_key
        self.environment = environment
        self.timeout = timeout
        self.retries = retries

        self.base_url = base_url or (
            'https://sandbox-api.lytewire.com' if environment == 'sandbox'
            else 'https://api.lytewire.com'
        )

        self.session = requests.Session()
        self.session.headers.update({
            'Authorization': f'Bearer {api_key}',
            'Content-Type': 'application/json',
            'User-Agent': 'LyteWire-Python-SDK/2.0.0',
            'X-LyteWire-Version': __version__
        })

        # Feature whitelist cache
        self._feature_cache: Optional[Dict[str, Any]] = None
        self._feature_cache_expiry: float = 0

    def _request(
        self,
        method: str,
        endpoint: str,
        data: Optional[Dict[str, Any]] = None,
        params: Optional[Dict[str, Any]] = None,
        **kwargs
    ) -> Dict[str, Any]:
        """
        Make an HTTP request to the API

        Args:
            method (str): HTTP method
            endpoint (str): API endpoint (without base URL)
            data (dict, optional): Request body data
            params (dict, optional): Query parameters
            **kwargs: Additional arguments for requests

        Returns:
            dict: Response data

        Raises:
            LyteWireError: If the API returns an error
        """
        url = f"{self.base_url}/api/v1/enterprise/{self.tenant_id}{endpoint}"

        request_kwargs = {
            'timeout': self.timeout,
            **kwargs
        }

        if data:
            request_kwargs['json'] = data
        if params:
            request_kwargs['params'] = params

        last_exception = None

        for attempt in range(self.retries + 1):
            try:
                logger.debug(f"Making {method} request to {url}")
                response = self.session.request(method, url, **request_kwargs)

                if response.status_code >= 200 and response.status_code < 300:
                    return response.json()

                try:
                    error_data = response.json()
                    error_message = error_data.get('message', f'HTTP {response.status_code}')
                    error_code = error_data.get('code')
                except:
                    error_message = f'HTTP {response.status_code}: {response.text}'

                raise LyteWireError(error_message, response.status_code, error_code)

            except requests.exceptions.RequestException as e:
                last_exception = e
                if attempt < self.retries:
                    wait_time = 2 ** attempt  # Exponential backoff
                    logger.warning(f"Request failed (attempt {attempt + 1}), retrying in {wait_time}s: {e}")
                    time.sleep(wait_time)
                else:
                    raise LyteWireError(f"Request failed after {self.retries + 1} attempts: {str(e)}")

        if last_exception:
            raise LyteWireError(f"Network error: {str(last_exception)}")

    # ============================================================================
    # USERS API
    # ============================================================================

    def get_users(
        self,
        page: int = 1,
        limit: int = 20,
        status: Optional[str] = None
    ) -> Dict[str, Any]:
        """
        List users

        Args:
            page (int, optional): Page number. Defaults to 1.
            limit (int, optional): Results per page. Defaults to 20.
            status (str, optional): Filter by status.

        Returns:
            dict: Users list with pagination
        """
        params = {'page': page, 'limit': limit}
        if status:
            params['status'] = status

        return self._request('GET', '/users', params=params)

    def get_user(self, user_id: str) -> Dict[str, Any]:
        """
        Get a specific user

        Args:
            user_id (str): User ID

        Returns:
            dict: User data
        """
        return self._request('GET', f'/users/{user_id}')

    def create_user(self, user_data: Dict[str, Any]) -> Dict[str, Any]:
        """
        Create a new user

        Args:
            user_data (dict): User data with required fields:
                - email (str): User email
                - first_name (str): First name
                - last_name (str): Last name
                - phone (str, optional): Phone number
                - date_of_birth (str, optional): Date of birth (YYYY-MM-DD)

        Returns:
            dict: Created user data
        """
        return self._request('POST', '/users', data=user_data)

    def update_user(self, user_id: str, user_data: Dict[str, Any]) -> Dict[str, Any]:
        """
        Update a user

        Args:
            user_id (str): User ID
            user_data (dict): Updated user data

        Returns:
            dict: Updated user data
        """
        return self._request('PUT', f'/users/{user_id}', data=user_data)

    def delete_user(self, user_id: str) -> Dict[str, Any]:
        """
        Delete a user

        Args:
            user_id (str): User ID

        Returns:
            dict: Deletion confirmation
        """
        return self._request('DELETE', f'/users/{user_id}')

    # ============================================================================
    # TRANSACTIONS API
    # ============================================================================

    def get_transactions(
        self,
        page: int = 1,
        limit: int = 20,
        status: Optional[str] = None,
        date_from: Optional[str] = None,
        date_to: Optional[str] = None
    ) -> Dict[str, Any]:
        """
        List transactions

        Args:
            page (int, optional): Page number. Defaults to 1.
            limit (int, optional): Results per page. Defaults to 20.
            status (str, optional): Filter by status.
            date_from (str, optional): Start date (YYYY-MM-DD).
            date_to (str, optional): End date (YYYY-MM-DD).

        Returns:
            dict: Transactions list with pagination
        """
        params = {'page': page, 'limit': limit}
        if status:
            params['status'] = status
        if date_from:
            params['date_from'] = date_from
        if date_to:
            params['date_to'] = date_to

        return self._request('GET', '/transactions', params=params)

    def get_transaction(self, transaction_id: str) -> Dict[str, Any]:
        """
        Get a specific transaction

        Args:
            transaction_id (str): Transaction ID

        Returns:
            dict: Transaction data
        """
        return self._request('GET', f'/transactions/{transaction_id}')

    def create_transaction(self, transaction_data: Dict[str, Any]) -> Dict[str, Any]:
        """
        Create a transaction

        Args:
            transaction_data (dict): Transaction data with required fields:
                - user_id (str): User ID
                - amount (float): Transaction amount
                - currency (str): Currency code
                - type (str): Transaction type

        Returns:
            dict: Created transaction data
        """
        return self._request('POST', '/transactions', data=transaction_data)

    # ============================================================================
    # WALLETS API
    # ============================================================================

    def get_wallets(self, user_id: Optional[str] = None) -> Dict[str, Any]:
        """
        List wallets

        Args:
            user_id (str, optional): Filter by user ID.

        Returns:
            dict: Wallets list
        """
        params = {}
        if user_id:
            params['user_id'] = user_id

        return self._request('GET', '/wallets', params=params)

    def get_wallet(self, wallet_id: str) -> Dict[str, Any]:
        """
        Get a specific wallet

        Args:
            wallet_id (str): Wallet ID

        Returns:
            dict: Wallet data
        """
        return self._request('GET', f'/wallets/{wallet_id}')

    def create_wallet(self, wallet_data: Dict[str, Any]) -> Dict[str, Any]:
        """
        Create a wallet

        Args:
            wallet_data (dict): Wallet data with required fields:
                - user_id (str): User ID
                - currency (str): Currency code

        Returns:
            dict: Created wallet data
        """
        return self._request('POST', '/wallets', data=wallet_data)

    def get_wallet_balance(self, wallet_id: str) -> Dict[str, Any]:
        """
        Get wallet balance

        Args:
            wallet_id (str): Wallet ID

        Returns:
            dict: Wallet balance data
        """
        return self._request('GET', f'/wallets/{wallet_id}/balance')

    # ============================================================================
    # ANALYTICS API
    # ============================================================================

    def get_analytics_overview(self, period: str = 'month') -> Dict[str, Any]:
        """
        Get analytics overview

        Args:
            period (str, optional): Time period ('day', 'week', 'month', 'year'). Defaults to 'month'.

        Returns:
            dict: Analytics data
        """
        return self._request('GET', '/analytics/overview', params={'period': period})

    def get_user_analytics(self, period: str = 'month') -> Dict[str, Any]:
        """
        Get user analytics

        Args:
            period (str, optional): Time period. Defaults to 'month'.

        Returns:
            dict: User analytics data
        """
        return self._request('GET', '/analytics/users', params={'period': period})

    def get_transaction_analytics(self, period: str = 'month') -> Dict[str, Any]:
        """
        Get transaction analytics

        Args:
            period (str, optional): Time period. Defaults to 'month'.

        Returns:
            dict: Transaction analytics data
        """
        return self._request('GET', '/analytics/transactions', params={'period': period})

    # ============================================================================
    # WEBHOOKS API
    # ============================================================================

    def get_webhooks(self) -> List[Dict[str, Any]]:
        """
        List webhooks

        Returns:
            list: Webhooks list
        """
        return self._request('GET', '/webhooks')

    def create_webhook(self, webhook_data: Dict[str, Any]) -> Dict[str, Any]:
        """
        Create a webhook

        Args:
            webhook_data (dict): Webhook data with required fields:
                - name (str): Webhook name
                - url (str): Webhook URL
                - events (list): Events to subscribe to

        Returns:
            dict: Created webhook data
        """
        return self._request('POST', '/webhooks', data=webhook_data)

    def test_webhook(self, webhook_id: str) -> Dict[str, Any]:
        """
        Test a webhook

        Args:
            webhook_id (str): Webhook ID

        Returns:
            dict: Test result
        """
        return self._request('POST', f'/webhooks/{webhook_id}/test')

    # ============================================================================
    # API KEYS API
    # ============================================================================

    def get_api_keys(self) -> List[Dict[str, Any]]:
        """
        List API keys

        Returns:
            list: API keys list
        """
        return self._request('GET', '/api-keys')

    def create_api_key(self, key_data: Dict[str, Any]) -> Dict[str, Any]:
        """
        Create an API key

        Args:
            key_data (dict): API key data with required fields:
                - name (str): Key name
                - tier (str, optional): API tier. Defaults to 'starter'.

        Returns:
            dict: Created API key data
        """
        return self._request('POST', '/api-keys', data=key_data)

    def regenerate_api_key(self, key_id: str) -> Dict[str, Any]:
        """
        Regenerate an API key

        Args:
            key_id (str): API key ID

        Returns:
            dict: New API key data
        """
        return self._request('PATCH', f'/api-keys/{key_id}/regenerate')

    def delete_api_key(self, key_id: str) -> Dict[str, Any]:
        """
        Delete an API key

        Args:
            key_id (str): API key ID

        Returns:
            dict: Deletion confirmation
        """
        return self._request('DELETE', f'/api-keys/{key_id}')

    # ============================================================================
    # FEATURE WHITELIST API
    # ============================================================================

    def get_enabled_features(self, force_refresh: bool = False) -> Dict[str, Any]:
        """
        Get enabled features for this tenant (cached for 5 minutes)

        Args:
            force_refresh (bool): Force refresh from server

        Returns:
            dict: Enabled features
        """
        now = time.time()
        
        if not force_refresh and self._feature_cache and now < self._feature_cache_expiry:
            return self._feature_cache

        features = self._request('GET', '/features/enabled')
        self._feature_cache = features
        self._feature_cache_expiry = now + (5 * 60)  # 5 minutes
        
        return features

    def get_available_features(self) -> Dict[str, Any]:
        """
        Get available features with tier requirements

        Returns:
            dict: Available features by category
        """
        return self._request('GET', '/features/available')

    def is_feature_enabled(self, feature_name: str) -> bool:
        """
        Check if a specific feature is enabled

        Args:
            feature_name (str): Feature name (e.g., 'social_twitter', 'merchants')

        Returns:
            bool: Whether feature is enabled
        """
        features = self.get_enabled_features()
        return features.get(feature_name, False) is True

    def update_features(self, features: Dict[str, bool]) -> Dict[str, Any]:
        """
        Update enabled features (requires admin permissions)

        Args:
            features (dict): Features to enable/disable

        Returns:
            dict: Updated feature list
        """
        result = self._request('PUT', '/features/update', data=features)
        self._feature_cache = None  # Invalidate cache
        return result

    def get_feature_tiers(self) -> Dict[str, Any]:
        """
        Get feature tier packages

        Returns:
            dict: Available tier packages with pricing
        """
        return self._request('GET', '/features/tiers')

    def apply_feature_tier(self, tier_name: str) -> Dict[str, Any]:
        """
        Apply a feature tier package

        Args:
            tier_name (str): Tier name ('starter', 'professional', 'enterprise')

        Returns:
            dict: Applied tier details
        """
        result = self._request('POST', f'/features/tiers/{tier_name}/apply')
        self._feature_cache = None  # Invalidate cache
        return result

    # ============================================================================
    # SOCIAL IDENTITY API
    # ============================================================================

    def get_available_identifiers(self) -> Dict[str, Any]:
        """
        Get available social identifier types for this tenant

        Returns:
            dict: Available identifier types with validation rules
        """
        return self._request('GET', '/identifiers/types')

    def validate_identifier(self, identifier: str) -> Dict[str, Any]:
        """
        Validate a social identifier

        Args:
            identifier (str): Identifier to validate (phone, email, @twitter:user, etc.)

        Returns:
            dict: Validation result with detected type and resolved wallet
        """
        return self._request('POST', '/identifiers/validate', data={'identifier': identifier})

    def resolve_identifier(self, identifier: str) -> Dict[str, Any]:
        """
        Resolve identifier to wallet address

        Args:
            identifier (str): Social identifier

        Returns:
            dict: Resolved wallet address and user info
        """
        from urllib.parse import quote
        return self._request('GET', f'/identifiers/resolve/{quote(identifier)}')

    def link_social_identity(
        self,
        platform: str,
        handle: str,
        verification_code: Optional[str] = None
    ) -> Dict[str, Any]:
        """
        Link a social identity to user account

        Args:
            platform (str): Platform name (twitter, instagram, telegram, etc.)
            handle (str): Social handle
            verification_code (str, optional): Verification code if required

        Returns:
            dict: Link result
        """
        data = {'platform': platform, 'handle': handle}
        if verification_code:
            data['verification_code'] = verification_code
        return self._request('POST', '/identifiers/link', data=data)

    def get_linked_identities(self, user_id: str) -> Dict[str, Any]:
        """
        Get linked social identities for a user

        Args:
            user_id (str): User ID

        Returns:
            dict: Linked identities
        """
        return self._request('GET', f'/users/{user_id}/identities')

    # ============================================================================
    # SOCIAL PAYMENTS API
    # ============================================================================

    def send_social_payment(
        self,
        recipient: str,
        amount: float,
        token: str,
        note: Optional[str] = None,
        metadata: Optional[Dict[str, Any]] = None
    ) -> Dict[str, Any]:
        """
        Send payment to social identifier

        Args:
            recipient (str): Recipient identifier (phone, email, @twitter:user, etc.)
            amount (float): Payment amount
            token (str): Payment token (AE_COIN, FDUSD, USDT, etc.)
            note (str, optional): Payment note
            metadata (dict, optional): Additional metadata

        Returns:
            dict: Payment result

        Raises:
            LyteWireError: If identifier is invalid or not enabled
        """
        # Validate identifier first
        validation = self.validate_identifier(recipient)
        
        if not validation.get('valid'):
            raise LyteWireError(
                f"Invalid identifier: {validation.get('error')}",
                400,
                'INVALID_IDENTIFIER'
            )

        if not validation.get('enabled'):
            raise LyteWireError(
                f"Identifier type '{validation.get('type')}' is not enabled for this tenant",
                403,
                'IDENTIFIER_NOT_ENABLED'
            )

        return self._request('POST', '/payments/social', data={
            'recipient': recipient,
            'amount': amount,
            'token': token,
            'note': note,
            'metadata': metadata
        })

    def request_social_payment(
        self,
        from_identifier: str,
        amount: float,
        token: str,
        note: Optional[str] = None
    ) -> Dict[str, Any]:
        """
        Request payment from social identifier

        Args:
            from_identifier (str): Payer identifier
            amount (float): Requested amount
            token (str): Payment token
            note (str, optional): Request note

        Returns:
            dict: Payment request result
        """
        return self._request('POST', '/payments/request', data={
            'from': from_identifier,
            'amount': amount,
            'token': token,
            'note': note
        })

    # ============================================================================
    # BUSINESS ACCOUNTS API
    # ============================================================================

    def create_business_account(
        self,
        business_name: str,
        industry: Optional[str] = None,
        jurisdiction: Optional[str] = None,
        approval_threshold: Optional[float] = None,
        approvers: Optional[List[str]] = None
    ) -> Dict[str, Any]:
        """
        Create a business account

        Args:
            business_name (str): Business name
            industry (str, optional): Industry type
            jurisdiction (str, optional): Jurisdiction code
            approval_threshold (float, optional): Amount threshold for approvals
            approvers (list, optional): Approver wallet addresses

        Returns:
            dict: Created business account
        """
        data = {'business_name': business_name}
        if industry:
            data['industry'] = industry
        if jurisdiction:
            data['jurisdiction'] = jurisdiction
        if approval_threshold:
            data['approval_threshold'] = approval_threshold
        if approvers:
            data['approvers'] = approvers
        
        return self._request('POST', '/business/accounts', data=data)

    def get_business_accounts(self) -> List[Dict[str, Any]]:
        """
        Get business accounts

        Returns:
            list: Business accounts list
        """
        return self._request('GET', '/business/accounts')

    def initiate_business_payment(
        self,
        business_id: str,
        recipient: str,
        amount: float,
        token: str,
        note: Optional[str] = None
    ) -> Dict[str, Any]:
        """
        Initiate business payment (may require approval)

        Args:
            business_id (str): Business account ID
            recipient (str): Recipient identifier
            amount (float): Payment amount
            token (str): Payment token
            note (str, optional): Payment note

        Returns:
            dict: Payment or pending approval
        """
        return self._request('POST', '/business/payments/initiate', data={
            'business_id': business_id,
            'recipient': recipient,
            'amount': amount,
            'token': token,
            'note': note
        })

    def get_pending_approvals(self, business_id: str) -> List[Dict[str, Any]]:
        """
        Get pending approvals for business account

        Args:
            business_id (str): Business account ID

        Returns:
            list: Pending approvals list
        """
        return self._request('GET', f'/business/accounts/{business_id}/pending')

    def approve_payment(self, payment_id: str) -> Dict[str, Any]:
        """
        Approve a pending payment

        Args:
            payment_id (str): Pending payment ID

        Returns:
            dict: Approval result
        """
        return self._request('POST', f'/business/payments/{payment_id}/approve')

    def reject_payment(self, payment_id: str, reason: Optional[str] = None) -> Dict[str, Any]:
        """
        Reject a pending payment

        Args:
            payment_id (str): Pending payment ID
            reason (str, optional): Rejection reason

        Returns:
            dict: Rejection result
        """
        data = {}
        if reason:
            data['reason'] = reason
        return self._request('POST', f'/business/payments/{payment_id}/reject', data=data)

    # ============================================================================
    # CROSS-BORDER PAYMENTS API
    # ============================================================================

    def get_cross_border_info(self, from_country: str, to_country: str) -> Dict[str, Any]:
        """
        Get cross-border limits and fees

        Args:
            from_country (str): Source country code
            to_country (str): Destination country code

        Returns:
            dict: Limits and fees for corridor
        """
        return self._request('GET', f'/cross-border/info?from={from_country}&to={to_country}')

    def initiate_cross_border_transfer(
        self,
        recipient: str,
        amount: float,
        source_currency: str,
        target_currency: str,
        note: Optional[str] = None
    ) -> Dict[str, Any]:
        """
        Initiate cross-border transfer

        Args:
            recipient (str): Recipient identifier
            amount (float): Transfer amount
            source_currency (str): Source currency
            target_currency (str): Target currency
            note (str, optional): Transfer note

        Returns:
            dict: Transfer result
        """
        return self._request('POST', '/cross-border/transfer', data={
            'recipient': recipient,
            'amount': amount,
            'source_currency': source_currency,
            'target_currency': target_currency,
            'note': note
        })

    # ============================================================================
    # ADVANCED ANALYTICS API
    # ============================================================================

    def get_dashboard_metrics(self, time_range: str = 'month') -> Dict[str, Any]:
        """
        Get dashboard metrics

        Args:
            time_range (str): Time range (hour, day, week, month, quarter, year)

        Returns:
            dict: Dashboard metrics
        """
        return self._request('GET', f'/analytics/dashboard?time_range={time_range}')

    def get_revenue_metrics(self, time_range: str = 'month') -> Dict[str, Any]:
        """
        Get revenue metrics

        Args:
            time_range (str): Time range

        Returns:
            dict: Revenue metrics with projections
        """
        return self._request('GET', f'/analytics/revenue?time_range={time_range}')

    def export_analytics(
        self,
        format: str,
        start_date: str,
        end_date: str,
        metrics: Optional[List[str]] = None
    ) -> Dict[str, Any]:
        """
        Export analytics data

        Args:
            format (str): Export format (csv, json, xlsx)
            start_date (str): Start date (YYYY-MM-DD)
            end_date (str): End date (YYYY-MM-DD)
            metrics (list, optional): Metrics to include

        Returns:
            dict: Export job result with download URL
        """
        data = {
            'format': format,
            'start_date': start_date,
            'end_date': end_date
        }
        if metrics:
            data['metrics'] = metrics
        
        return self._request('POST', '/analytics/export', data=data)

    def close(self):
        """Close the HTTP session"""
        self.session.close()