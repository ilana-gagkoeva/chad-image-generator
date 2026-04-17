document.addEventListener('DOMContentLoaded', function () {
    const submitButton = document.getElementById('chad-image-submit');
    const modelInput = document.getElementById('chad-image-model');
    const promptInput = document.getElementById('chad-image-prompt');
    const aspectRatioInput = document.getElementById('chad-image-aspect-ratio');
    const sizePresetInput = document.getElementById('chad-image-size-preset');
    const imageInput = document.getElementById('chad-image-files');
    const statusBox = document.getElementById('chad-image-status');
    const resultBox = document.getElementById('chad-image-result');

    if (!submitButton) {
        return;
    }

    submitButton.addEventListener('click', async function () {
        const prompt = promptInput.value.trim();

        if (!prompt) {
            statusBox.textContent = 'Введите prompt.';
            return;
        }

        if (prompt.length > 1000) {
            statusBox.textContent = 'Prompt должен быть не длиннее 1000 символов.';
            return;
        }

        if (imageInput.files.length > 5) {
            statusBox.textContent = 'Можно прикрепить максимум 5 фото.';
            return;
        }

        submitButton.disabled = true;
        statusBox.textContent = 'Отправляю запрос...';
        resultBox.innerHTML = '';

        const formData = new FormData();

        formData.append('action', 'chad_image_generate');
        formData.append('nonce', chadImageConfig.nonce);
        formData.append('model', modelInput.value);
        formData.append('prompt', prompt);
        formData.append('aspect_ratio', aspectRatioInput.value);
        formData.append('size_preset', sizePresetInput.value);

        for (let i = 0; i < imageInput.files.length; i++) {
            formData.append('images[]', imageInput.files[i]);
        }

        try {
            const response = await fetch(chadImageConfig.ajaxUrl, {
                method: 'POST',
                body: formData
            });

            const json = await response.json();

            if (!json.success) {
                statusBox.textContent = 'Ошибка: ' + (json.data?.message || 'unknown error');

                if (json.data?.raw) {
                    resultBox.innerHTML = '<pre>' + escapeHtml(JSON.stringify(json.data.raw, null, 2)) + '</pre>';
                }

                submitButton.disabled = false;
                return;
            }

            const contentId = json.data.content_id;

            statusBox.textContent = 'Генерация запущена. Жду результат...';
            pollChadStatus(contentId);

        } catch (error) {
            statusBox.textContent = 'Ошибка запроса: ' + error.message;
            submitButton.disabled = false;
        }
    });

    async function pollChadStatus(contentId) {
        let attempts = 0;
        const maxAttempts = 80;

        const interval = setInterval(async function () {
            attempts++;

            const formData = new FormData();
            formData.append('action', 'chad_image_check_status');
            formData.append('nonce', chadImageConfig.nonce);
            formData.append('content_id', contentId);

            try {
                const response = await fetch(chadImageConfig.ajaxUrl, {
                    method: 'POST',
                    body: formData
                });

                const json = await response.json();

                if (!json.success) {
                    statusBox.textContent = 'Ошибка проверки: ' + (json.data?.message || 'unknown error');

                    if (json.data?.raw) {
                        resultBox.innerHTML = '<pre>' + escapeHtml(JSON.stringify(json.data.raw, null, 2)) + '</pre>';
                    }

                    clearInterval(interval);
                    submitButton.disabled = false;
                    return;
                }

                const data = json.data;

                if (data.status === 'completed') {
                    clearInterval(interval);
                    statusBox.textContent = 'Готово!';
                    renderImages(data.output || []);
                    submitButton.disabled = false;
                    return;
                }

                if (data.status === 'failed') {
                    clearInterval(interval);
                    statusBox.textContent = 'Генерация не удалась: ' + (data.error_message || 'unknown error');
                    submitButton.disabled = false;
                    return;
                }

                if (data.status === 'cancelled') {
                    clearInterval(interval);
                    statusBox.textContent = 'Генерация отменена.';
                    submitButton.disabled = false;
                    return;
                }

                statusBox.textContent = `Генерация в процессе... ${attempts}/${maxAttempts}`;

                if (attempts >= maxAttempts) {
                    clearInterval(interval);
                    statusBox.textContent = 'Результат не пришёл. Попробуйте проверить позже.';
                    submitButton.disabled = false;
                }

            } catch (error) {
                clearInterval(interval);
                statusBox.textContent = 'Ошибка проверки статуса: ' + error.message;
                submitButton.disabled = false;
            }
        }, 3000);
    }

    function renderImages(urls) {
        if (!Array.isArray(urls) || urls.length === 0) {
            resultBox.innerHTML = '<p>API не вернул изображения.</p>';
            return;
        }

        resultBox.innerHTML = urls.map(function (url) {
            const safeUrl = escapeHtml(url);

            return `
                <div class="chad-image-result-item">
                    <img src="${safeUrl}" alt="Generated image">
                    <p>
                        <a href="${safeUrl}" target="_blank" rel="noopener">
                            Открыть изображение
                        </a>
                    </p>
                </div>
            `;
        }).join('');
    }

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }
});