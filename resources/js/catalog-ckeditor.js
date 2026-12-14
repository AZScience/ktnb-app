let ckeditorComposePreloadPromise = null;
let ckeditorComposeModule = null;



// CKEditor instances must not live on Alpine reactive state — proxies break editor internals.

const catalogEditorStore = new WeakMap();

const catalogMountState = new WeakMap();



export function preloadCatalogCkeditorCompose() {
    if (!ckeditorComposePreloadPromise) {
        ckeditorComposePreloadPromise = import('./ckeditor-compose.js')
            .then((mod) => {
                ckeditorComposeModule = mod;
                return mod;
            })
            .catch((error) => {
                ckeditorComposePreloadPromise = null;
                throw error;
            });
    }

    return ckeditorComposePreloadPromise;
}



export function catalogCkeditorKeys(formFields) {

    return (formFields || []).filter((field) => field.type === 'ckeditor').map((field) => field.key);

}



export function isCkeditorContentEmpty(html) {

    const raw = String(html || '').trim();

    if (!raw) {

        return true;

    }



    const text = raw.replace(/<[^>]*>/g, '').replace(/&nbsp;/gi, ' ').trim();

    if (text !== '') {

        return false;

    }



    return !/(<img\b|<video\b|<audio\b|<iframe\b|<figure\b|<oembed\b)/i.test(raw);

}



function editorMap(component) {

    let map = catalogEditorStore.get(component);

    if (!map) {

        map = Object.create(null);

        catalogEditorStore.set(component, map);

    }



    return map;

}



function mountState(component) {

    let state = catalogMountState.get(component);

    if (!state) {

        state = { promise: null };

        catalogMountState.set(component, state);

    }



    return state;

}



export function resetCatalogCkeditorState(component) {

    catalogEditorStore.delete(component);

    const state = catalogMountState.get(component);

    if (state) {

        state.promise = null;

    }

}



function catalogModalRoot(component, capturedRoot = null) {
    return capturedRoot ?? component?.$refs?.catalogModalForm ?? component?.$el ?? null;
}

function findCkeditorContainer(component, key, capturedRoot = null) {
    const selector = `[data-catalog-ckeditor-field="${key}"]`;
    const roots = [
        capturedRoot,
        component?.$refs?.catalogModalForm,
        component?.$el,
    ].filter((node) => node && typeof node.querySelector === 'function');

    for (const root of roots) {
        const found = root.querySelector(selector);
        if (found) {
            return found;
        }
    }

    const candidates = Array.from(document.querySelectorAll(selector));
    if (candidates.length === 0) {
        return null;
    }

    const visibleCandidate = candidates.find(
        (node) => node.offsetParent !== null || node.getClientRects().length > 0,
    );

    return visibleCandidate ?? candidates[0];
}

async function waitForVisibleContainer(component, key, capturedRoot = null, maxAttempts = 20) {
    for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
        const container = findCkeditorContainer(component, key, capturedRoot);
        if (container) {
            const visible = container.offsetParent !== null
                || container.getClientRects().length > 0;
            if (visible || attempt >= 8) {
                return container;
            }
        }

        await new Promise((resolve) => {
            requestAnimationFrame(resolve);
        });
    }

    return findCkeditorContainer(component, key, capturedRoot);
}

function cleanupOrphanEditorDom(container) {
    if (!container) {
        return;
    }

    if (container.style.display === 'none') {
        container.style.display = '';
    }

    const parent = container.parentElement;
    if (parent) {
        parent.querySelectorAll(':scope > .ck-editor').forEach((node) => node.remove());
    }

    if (container.querySelector('.ck-editor')) {
        container.innerHTML = '';
    }
}

export function catalogCkeditorMethods(ckeditorFieldKeys, formFields) {
    return {
        ckeditorMounting: false,
        ckeditorErrors: {},

        scheduleCatalogCkeditorMount() {
            void preloadCatalogCkeditorCompose();
            const capturedRoot = catalogModalRoot(this);
            this.$nextTick(() => {
                const nextRoot = catalogModalRoot(this, capturedRoot);
                requestAnimationFrame(() => {
                    void this.mountCatalogCkeditors(nextRoot);
                });
            });
        },

        async mountCatalogCkeditors(capturedRoot = null) {
            const state = mountState(this);
            if (state.promise) {
                return state.promise;
            }

            const initialRoot = catalogModalRoot(this, capturedRoot);
            this.ckeditorErrors = {};
            this.ckeditorMounting = true;
            state.promise = (async () => {
                await this.destroyCatalogCkeditors();

                if (this.dialogMode === 'view') {
                    return;
                }

                const { mountComposeEditor } = await preloadCatalogCkeditorCompose();

                const editors = editorMap(this);

                for (const key of ckeditorFieldKeys) {
                    const container = await waitForVisibleContainer(this, key, initialRoot);
                    if (!container) {
                        console.error('CKEditor container not found', key);
                        this.ckeditorErrors = { ...this.ckeditorErrors, [key]: 'Không tìm thấy vùng soạn thảo.' };
                        continue;
                    }

                    cleanupOrphanEditorDom(container);

                    const field = formFields.find((item) => item.key === key);
                    const initialValue = this.form[key] || '';

                    try {
                        editors[key] = await mountComposeEditor(container, {
                            placeholder: field?.placeholder || 'Nhập nội dung...',
                            initialData: initialValue,
                            onChange: (html) => {
                                this.form = { ...this.form, [key]: html };
                            },
                        });
                    } catch (error) {
                        console.error('CKEditor init failed', key, error);
                        this.ckeditorErrors = {
                            ...this.ckeditorErrors,
                            [key]: String(error?.message || error || 'Lỗi không xác định'),
                        };
                    }
                }

                this.syncCatalogCkeditorsToForm();
                if (this.initialForm) {
                    const syncedInitial = { ...this.initialForm };
                    for (const key of ckeditorFieldKeys) {
                        if (editors[key]) {
                            syncedInitial[key] = this.form[key];
                        }
                    }
                    this.initialForm = syncedInitial;
                }
            })();

            try {
                await state.promise;
            } finally {
                this.ckeditorMounting = false;
                state.promise = null;
            }
        },



        async ensureCatalogCkeditorsReady() {

            if (this.dialogMode === 'view') {

                return;

            }



            const editors = editorMap(this);

            const missingEditor = ckeditorFieldKeys.some((key) => !editors[key]);

            if (!missingEditor) {

                return;

            }



            const state = mountState(this);

            if (state.promise) {

                await state.promise;

                return;

            }



            await this.mountCatalogCkeditors();

        },



        async destroyCatalogCkeditors() {

            const editors = editorMap(this);

            const instances = ckeditorFieldKeys

                .map((key) => editors[key])

                .filter(Boolean);



            catalogEditorStore.delete(this);



            await Promise.all(

                instances.map(async (editor) => {

                    try {
                        const destroyFn = ckeditorComposeModule?.destroyComposeEditor;
                        await Promise.race([
                            destroyFn ? destroyFn(editor) : editor?.destroy?.(),
                            new Promise((resolve) => {
                                setTimeout(resolve, 3000);
                            }),
                        ]);
                    } catch {

                        // ignore

                    }

                }),

            );

        },



        syncCatalogCkeditorsToForm() {

            const editors = editorMap(this);



            for (const key of ckeditorFieldKeys) {

                const editor = editors[key];

                if (editor) {

                    this.form[key] = editor.getData();

                }

            }

        },

    };

}


