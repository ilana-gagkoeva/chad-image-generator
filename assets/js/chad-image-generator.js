document.addEventListener('DOMContentLoaded', function () {
    const submitButton = document.getElementById('chad-image-submit');
    const modelInput = document.getElementById('chad-image-model');
    const promptInput = document.getElementById('chad-image-prompt');
    const aspectRatioInput = document.getElementById('chad-image-aspect-ratio');
    const sizePresetInput = document.getElementById('chad-image-size-preset');
    const imageInput = document.getElementById('chad-image-files');
    const uploadWrap = document.getElementById('chad-image-upload-wrap');
    const previewBox = document.getElementById('chad-image-preview');
    const statusBox = document.getElementById('chad-image-status');
    const resultBox = document.getElementById('chad-image-result');

    if (!submitButton) {
        return;
    }

    const modelsWithImages = Array.isArray(chadImageConfig.modelsWithImages)
        ? chadImageConfig.modelsWithImages
        : [];

    const maxFiles = Number(chadImageConfig.maxFiles || 5);
    const maxFileSize = Number(chadImageConfig.maxFileSize || 10 * 1024 * 1024);

    let selectedFiles = [];

    init();

    function init() {
        updateUploadVisibility();
        updateFieldVisibility();
        renderPreview();

        modelInput.addEventListener('change', function () {
            const modelSupportsImages = supportsImages(modelInput.value);

            if (!modelSupportsImages && selectedFiles.length > 0) {
                selectedFiles = [];
                syncInputFiles();
                renderPreview();
            }

            updateUploadVisibility();
            updateFieldVisibility();
            statusBox.textContent = '';
        });

        imageInput.addEventListener('change', function (event) {
            handleFilesAdded(event.target.files);
        });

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

            if (!supportsImages(modelInput.value) && selectedFiles.length > 0) {
                statusBox.textContent = 'У выбранной модели нет поддержки загруженных фото.';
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

            if (supportsImages(modelInput.value)) {
                selectedFiles.forEach(function (file) {
                    formData.append('images[]', file);
                });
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
    }

    function supportsImages(model) {
        return modelsWithImages.includes(model);
    }

    function updateUploadVisibility() {
        const visible = supportsImages(modelInput.value);

        if (uploadWrap) {
            uploadWrap.style.display = visible ? '' : 'none';
        }
    }

    function updateFieldVisibility() {
        const model = modelInput.value;

        const showSizePreset = model === 'seedream-4';
        const sizePresetLabel = findLabelFor('chad-image-size-preset');

        if (sizePresetInput) {
            sizePresetInput.style.display = showSizePreset ? '' : 'none';
            if (!showSizePreset) {
                sizePresetInput.value = '';
            }
        }

        if (sizePresetLabel) {
            sizePresetLabel.style.display = showSizePreset ? '' : 'none';
        }
    }

    function findLabelFor(id) {
        return document.querySelector(`label[for="${id}"]`);
    }

    function handleFilesAdded(fileList) {
        if (!supportsImages(modelInput.value)) {
            selectedFiles = [];
            syncInputFiles();
            renderPreview();
            statusBox.textContent = 'У выбранной модели нет поддержки загруженных фото.';
            return;
        }

        const newFiles = Array.from(fileList || []);
        if (newFiles.length === 0) {
            return;
        }

        for (const file of newFiles) {
            if (!isValidImageType(file)) {
                statusBox.textContent = 'Допустимы только JPG, PNG и WEBP.';
                imageInput.value = '';
                return;
            }

            if (file.size > maxFileSize) {
                const maxMb = Math.round(maxFileSize / 1024 / 1024);
                statusBox.textContent = `Каждое фото должно быть меньше ${maxMb} MB.`;
                imageInput.value = '';
                return;
            }
        }

        selectedFiles = selectedFiles.concat(newFiles).slice(0, maxFiles);

        if (selectedFiles.length >= maxFiles && newFiles.length > 0) {
            statusBox.textContent = `Можно прикрепить максимум ${maxFiles} фото.`;
        } else {
            statusBox.textContent = '';
        }

        syncInputFiles();
        renderPreview();
        imageInput.value = '';
    }

    function removeFile(index) {
        selectedFiles = selectedFiles.filter(function (_, i) {
            return i !== index;
        });

        syncInputFiles();
        renderPreview();
    }

    function syncInputFiles() {
        const dt = new DataTransfer();

        selectedFiles.forEach(function (file) {
            dt.items.add(file);
        });

        imageInput.files = dt.files;
    }

    function renderPreview() {
        if (!previewBox) {
            return;
        }

        if (selectedFiles.length === 0) {
            previewBox.innerHTML = '';
            return;
        }

        previewBox.innerHTML = '';

        selectedFiles.forEach(function (file, index) {
            const item = document.createElement('div');
            item.className = 'chad-image-preview-item';

            const image = document.createElement('img');
            image.alt = file.name;

            const meta = document.createElement('div');
            meta.className = 'chad-image-preview-meta';

            const name = document.createElement('div');
            name.className = 'chad-image-preview-name';
            name.textContent = file.name;

            const size = document.createElement('div');
            size.className = 'chad-image-preview-size';
            size.textContent = formatBytes(file.size);

            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'chad-image-preview-remove';
            removeButton.textContent = 'Открепить';
            removeButton.addEventListener('click', function () {
                removeFile(index);
            });

            meta.appendChild(name);
            meta.appendChild(size);
            meta.appendChild(removeButton);

            item.appendChild(image);
            item.appendChild(meta);
            previewBox.appendChild(item);

            const reader = new FileReader();
            reader.onload = function (e) {
                image.src = e.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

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

    function isValidImageType(file) {
        return ['image/jpeg', 'image/png', 'image/webp'].includes(file.type);
    }

    function formatBytes(bytes) {
        if (bytes < 1024) {
            return bytes + ' B';
        }

        if (bytes < 1024 * 1024) {
            return (bytes / 1024).toFixed(1) + ' KB';
        }

        return (bytes / 1024 / 1024).toFixed(2) + ' MB';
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