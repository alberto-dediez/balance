Feature:
    Public verification of a signature envelope

    Scenario: Anyone can verify a partially signed request
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-verify-1" and account "mycompany" where the first of 2 signers has signed and the second has token "env-verify-token-1" exists
        When I go to "/es/signing/verify/env-verify-1"
        Then the response status should be 200
        Then I see a text "env-verify-1"
        Then I see a text "Firmado parcialmente"
        Then I see a text "aún no ha sido firmado por todas las partes"
        Then I do not see a text "signer1@example.com"

    Scenario: Anyone can verify a completed request
        Given account "MyCompany" with id "mycompany" exists
        Given completed signature envelope with id "env-verify-2" and account "mycompany" exists
        When I go to "/es/signing/verify/env-verify-2"
        Then the response status should be 200
        Then I see a text "Firma válida"
        Then I do not see a text "signer2@example.com"

    Scenario: The verification returns 404 for a non existent request
        When I go to "/es/signing/verify/00000000-0000-0000-0000-000000000000"
        Then the response status should be 404
