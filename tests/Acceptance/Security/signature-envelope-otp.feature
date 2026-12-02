Feature:
    Code verification before signing a document of a signature envelope

    Scenario: A valid token redirects to the code page when not verified
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-1" and account "mycompany" and token "env-otp-token-1" and a pending code exists
        When I go to "/es/signing/env-otp-token-1"
        Then the response status should be 302
        Then I am redirected to "/es/signing/env-otp-token-1/otp"

    Scenario: The code page shows a verification form
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-2" and account "mycompany" and token "env-otp-token-2" and a pending code exists
        When I go to "/es/signing/env-otp-token-2/otp"
        Then the response status should be 200
        Then I see a text "Verificar"

    Scenario: A correct code allows access to the signing page
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-3" and account "mycompany" and token "env-otp-token-3" and a pending code exists
        When I go to "/es/signing/env-otp-token-3/otp"
        When I submit the OTP from the last SMS to "/es/signing/env-otp-token-3/otp"
        Then the response status should be 302
        Then I am redirected to "/es/signing/env-otp-token-3"
        Then the response status should be 200

    Scenario: An incorrect code shows an error message
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-4" and account "mycompany" and token "env-otp-token-4" and a pending code exists
        When I go to "/es/signing/env-otp-token-4/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-4/otp"
        Then the response status should be 200
        Then I see a text "Código incorrecto"

    Scenario: After three wrong attempts the code is locked
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-5" and account "mycompany" and token "env-otp-token-5" and a pending code exists
        When I go to "/es/signing/env-otp-token-5/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-5/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-5/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-5/otp"
        Then the response status should be 200
        Then I see a text "máximo de intentos"

    Scenario: An unknown token returns 404 on the code page
        When I go to "/es/signing/this-token-does-not-exist/otp"
        Then the response status should be 404

    Scenario: Resending the code keeps the verification form
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-6" and account "mycompany" and token "env-otp-token-6" and a pending code exists
        When I go to "/es/signing/env-otp-token-6/otp"
        When I resend the OTP to "/es/signing/env-otp-token-6/otp"
        Then the response status should be 200
        Then I see a text "Verificar"

    Scenario: A code verified in another session does not give access to the signing page
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-7" and account "mycompany" and token "env-otp-token-7" and a pending code exists
        When I go to "/es/signing/env-otp-token-7/otp"
        When I submit the OTP from the last SMS to "/es/signing/env-otp-token-7/otp"
        Then I am redirected to "/es/signing/env-otp-token-7"
        When my session expires
        When I go to "/es/signing/env-otp-token-7"
        Then the response status should be 302
        Then I am redirected to "/es/signing/env-otp-token-7/otp"

    Scenario: The code page shows the phone number when the code is sent by WhatsApp
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-8" and account "mycompany" and token "env-otp-token-8" and a pending code by WhatsApp exists
        When I go to "/es/signing/env-otp-token-8/otp"
        Then the response status should be 200
        Then I see a text "Hemos enviado un código de 6 dígitos al número"
        When I submit a wrong OTP to "/es/signing/env-otp-token-8/otp"
        Then I see a text "Hemos enviado un código de 6 dígitos al número"

    Scenario: The code is blocked per signer after too many attempts
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-otp-limit" and account "mycompany" and token "env-otp-token-limit" and a pending code exists
        When I go to "/es/signing/env-otp-token-limit/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        Then I see a text "máximo de intentos"
        When I go to "/es/signing/env-otp-token-limit/otp"
        When I resend the OTP to "/es/signing/env-otp-token-limit/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        When I go to "/es/signing/env-otp-token-limit/otp"
        When I resend the OTP to "/es/signing/env-otp-token-limit/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        Then the response status should be 200
        When I submit a wrong OTP to "/es/signing/env-otp-token-limit/otp"
        Then the response status should be 429
