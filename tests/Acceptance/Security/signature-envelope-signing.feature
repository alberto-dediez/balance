Feature:
    Public signing page of a signature envelope accessible via token link

    Scenario: A valid token shows the signing form
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-sign-1" and account "mycompany" and 1 signers and token "env-sign-token-1" exists
        When I go to "/es/signing/env-sign-token-1"
        Then the response status should be 200
        Then I see a form
        Then I do not see a text "Firmante 1 de 1"

    Scenario: The second signer sees its turn
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-sign-2" and account "mycompany" where the first of 2 signers has signed and the second has token "env-sign-token-2" exists
        When I go to "/es/signing/env-sign-token-2"
        Then the response status should be 200
        Then I see a text "Firmante 2 de 2"

    Scenario: The link of a signer who already signed shows the already signed page
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-sign-3" and account "mycompany" and 2 signers and token "env-sign-token-3" exists
        When I go to "/es/signing/env-sign-token-3"
        When I press "Firmar documento"
        Then the response status should be 200
        Then I see a text "Documento firmado correctamente"
        Then I see a text "El documento se ha enviado al siguiente firmante."
        When I go to "/es/signing/env-sign-token-3"
        Then the response status should be 200
        Then I see a text "Ya has firmado este documento"

    Scenario: An unknown token returns 404
        When I go to "/es/signing/this-token-does-not-exist"
        Then the response status should be 404

    Scenario: The link of a cancelled request returns 404
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-sign-4" and account "mycompany" and 1 signers and token "env-sign-token-4" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-sign-4/cancel" with csrf token "cancel"
        When I go to "/es/signing/env-sign-token-4"
        Then the response status should be 404

    Scenario: A document modified after the request was created cannot be signed
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-sign-5" and account "mycompany" and 1 signers and token "env-sign-token-5" exists
        When I go to "/es/signing/env-sign-token-5"
        Given the document of signature envelope "env-sign-5" has been modified
        When I press "Firmar documento"
        Then the response status should be 409
        Then I see a text "El documento ha sido modificado"
