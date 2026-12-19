/**
 * AuthForm Mundo Masculino
 * CreatedBy: Cainhooow
 * With: KairosDev
 */
document.addEventListener('DOMContentLoaded', function () {
    const toggleButtons = document.querySelectorAll('.mundom-toggle-password');
    toggleButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const input = button.previousElementSibling;
            const icon = button.querySelector('.mundom-eye-icon');
            if (input.type === 'password') {
                input.type = 'text';
                icon.textContent = '🙈';
                button.setAttribute('aria-label', 'Ocultar senha');
            } else {
                input.type = 'password';
                icon.textContent = '👁';
                button.setAttribute('aria-label', 'Mostrar senha');
            }
        });
    });

    const authContainer = document.querySelector('.mundom-auth-container');
    const sections = {
        login: document.getElementById('mundom-login-section'),
        register: document.getElementById('mundom-register-section'),
        forgot: document.getElementById('mundom-forgot-section'),
        reset: document.getElementById('mundom-reset-section')
    };

    function switchForm(target) {
        if (!authContainer || !sections[target] || sections[target].classList.contains('active')) return;

        authContainer.classList.add('transitioning');
        const currentActive = document.querySelector('.mundom-form-section.active');
        if (currentActive) {
            currentActive.style.transform = 'translateX(-100%)';
            currentActive.style.opacity = '0';
        }
        setTimeout(() => {
            Object.values(sections).forEach(section => {
                if (section) {
                    section.classList.remove('active');
                    section.style.transform = 'translateX(100%)';
                    section.style.opacity = '0';
                }
            });
            const targetSection = sections[target];
            if (targetSection) {
                targetSection.classList.add('active');
                setTimeout(() => {
                    targetSection.style.transform = 'translateX(0)';
                    targetSection.style.opacity = '1';
                    authContainer.classList.remove('transitioning');
                }, 50);
            }
        }, 300);
    }

    const switchButtons = document.querySelectorAll('.mundom-switch-btn, .mundom-forgot-link');
    switchButtons.forEach(button => {
        button.addEventListener('click', () => {
            const target = button.getAttribute('data-target');
            switchForm(target);
        });
    });


    const forms = document.querySelectorAll('.mundom-form-control');
    forms.forEach(function (form) {
        const inputs = form.querySelectorAll('input[required]');

        inputs.forEach(function (input) {
            input.addEventListener('blur', function () { validateField(input); });
            input.addEventListener('input', function () { if (input.closest('.mundo-m-form-field').classList.contains('error')) { validateField(input); } });
        });

        form.addEventListener('submit', function (e) {
            let isValid = true;
            const submitBtn = form.querySelector('.mundom-submit-btn');
            inputs.forEach(function (input) { if (!validateField(input)) { isValid = false; } });

            if (!isValid) {
                e.preventDefault();
                showFormMessage('Por favor, corrija os campos em vermelho.', 'error');
            } else if (submitBtn && !submitBtn.disabled) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="mundom-loading-spinner"></span>Entrando no time...';
                submitBtn.classList.add('loading');
            }
        });
    });

    function validateField(field) {
        const fieldContainer = field.closest('.mundo-m-form-field');
        const value = field.value.trim();
        let isValid = true;
        fieldContainer.classList.remove('error', 'success');
        if (field.hasAttribute('required') && !value) {
            isValid = false;
        }
        if (value) {
            if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) isValid = false;
            if (field.type === 'password' && value.length < 6) isValid = false;
        }
        fieldContainer.classList.toggle('error', !isValid);
        fieldContainer.classList.toggle('success', isValid && value);
        return isValid;
    }

    function showFormMessage(message, type = 'info') {
        const existingMessage = document.querySelector('.mundom-form-message');
        if (existingMessage) existingMessage.remove();

        const messageDiv = document.createElement('div');
        messageDiv.className = `mundom-form-message mundom-message-${type}`;
        messageDiv.textContent = message;

        const activeSection = document.querySelector('.mundom-form-section.active');
        if (activeSection) {
            const form = activeSection.querySelector('.mundom-form-control');
            form.insertBefore(messageDiv, form.firstChild);
            setTimeout(() => {
                messageDiv.style.opacity = '0';
                setTimeout(() => messageDiv.remove(), 300);
            }, 5000);
        }
    }

    const urlParams = new URLSearchParams(window.location.search);

    if (urlParams.has('section') && urlParams.get('section') === 'reset' && urlParams.has('token')) {
        const token = urlParams.get('token');
        const tokenField = document.getElementById('reset_token_field');
        if (tokenField) tokenField.value = token;
        switchForm('reset');
    }

    if (urlParams.has('section') && urlParams.get('section') === 'register' && urlParams.has('action')) {
        const action = urlParams.get('action');
        switch (action) {
            case 'new-user':
                switchForm('register');
        }
    }

    if (urlParams.has('login_error')) {
        const message = urlParams.get('login_error') === 'invalid_credentials' ? 'Usuário ou senha incorretos.' : 'Por favor, preencha todos os campos.';
        showFormMessage(message, 'error');
    }

    if (urlParams.has('register_error')) {
        let message;
        switch (urlParams.get('register_error')) {
            case 'user_exists': message = 'Este usuário ou e-mail já existe.'; break;
            case 'registration_failed': message = 'Falha no registro. Tente novamente.'; break;
            default: message = 'Por favor, preencha todos os campos obrigatórios.';
        }
        switchForm('register');
        setTimeout(() => showFormMessage(message, 'error'), 500);
    }

    if (urlParams.has('forgot_error')) {
        let message;
        switch (urlParams.get('forgot_error')) {
            case 'email_not_found': message = 'Nenhuma conta foi encontrada com este e-mail.'; break;
            case 'send_failed': message = 'Não foi possível enviar o e-mail. Tente mais tarde.'; break;
            case 'config_error': message = 'Erro de configuração. Contate o administrador.'; break;
            default: message = 'Por favor, digite seu endereço de e-mail.';
        }
        switchForm('forgot');
        setTimeout(() => showFormMessage(message, 'error'), 500);
    }

    if (urlParams.has('forgot_success')) {
        switchForm('forgot');
        setTimeout(() => showFormMessage('Link de recuperação enviado! Verifique sua caixa de entrada.', 'success'), 500);
    }

    if (urlParams.has('reset_error')) {
        let message;
        switch (urlParams.get('reset_error')) {
            case 'password_mismatch': message = 'As senhas digitadas não coincidem.'; break;
            case 'invalid_token': message = 'O link de redefinição é inválido ou já foi usado.'; break;
            case 'expired_token': message = 'O link de redefinição expirou. Solicite um novo.'; break;
            case 'invalid_password': message = 'Não foi possível aceitar essa senha. Tente outra senha.'; break;
            default: message = 'Por favor, preencha os dois campos de senha.';
        }
        const token = urlParams.get('token');
        if (token) document.getElementById('reset_token_field').value = token;
        switchForm('reset');
        setTimeout(() => showFormMessage(message, 'error'), 500);
    }

    if (urlParams.has('reset_success')) {
        switchForm('login');
        setTimeout(() => showFormMessage('Senha redefinida com sucesso! Você já pode fazer o login.', 'success'), 500);
    }

    const submitButtons = document.querySelectorAll('.mundom-submit-btn');
    submitButtons.forEach(function (button) {
        const originalButtonText = button.innerHTML;
        window.addEventListener('pageshow', function () {
            button.disabled = false;
            button.innerHTML = originalButtonText;
            button.classList.remove('loading');
        });
    });

    if (Array.from(urlParams.keys()).some(key => key.includes('error') || key.includes('success'))) {
        const authContainer = document.querySelector('.mundom-auth-container');
        if (authContainer) {
            setTimeout(() => authContainer.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100);
        }
    }

    console.log('Auth Form Mundo Masculino - Script carregado com sucesso!');
});
/**
 * AuthForm Mundo Masculino
 * CreatedBy: Cainhooow
 * With: KairosDev
 */
