Feature:
    Ability to cancel a signature envelope in web

    Scenario: As admin I can cancel a partially signed request and its link stops working
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-cancel-1" and account "mycompany" where the first of 2 signers has signed and the second has token "env-cancel-token-1" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-cancel-1/cancel" with csrf token "cancel"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Se ha cancelado la solicitud de firma env-cancel-1"
        Then I see a text "Cancelado"
        When I go to "/es/signing/env-cancel-token-1"
        Then the response status should be 404

    Scenario: A completed request can't be cancelled
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-cancel-2" and account "mycompany" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-cancel-2/cancel" with csrf token "cancel"
        Then the response status should be 403

    Scenario: Cancelling without csrf token is rejected
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-cancel-3" and account "mycompany" and 2 signers and token "env-cancel-token-3" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-cancel-3/cancel"
        Then the response status should be 403
