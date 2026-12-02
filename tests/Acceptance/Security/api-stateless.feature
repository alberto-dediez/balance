Feature:
    The API does not keep the authentication in a session

    Scenario: A revoked api token cannot be replayed through a session cookie
        Given account "MyCompany" with id "333" allows api tokens
        Given user "user@dediez.software" with role "ROLE_USER" of account "333" exists
        Given user "user@dediez.software" has an api token "hyd_valid_token_of_user_0000000000000000000000" named "Integration"
        When I send a POST request to "/api/login" with body:
        """
        {
            "username": "user@dediez.software",
            "password": "hyd_valid_token_of_user_0000000000000000000000"
        }
        """
        Then the status code should be 200
        Then the response should not set a session cookie
        When I use the token of the response as bearer
        When I send a GET request to "/api/users/me"
        Then the status code should be 200
        Then the response should not set a session cookie
        Given the api token "hyd_valid_token_of_user_0000000000000000000000" is revoked
        When I stop sending the bearer token
        When I send a GET request to "/api/users/me" handled by the firewall
        Then the status code should be 401
