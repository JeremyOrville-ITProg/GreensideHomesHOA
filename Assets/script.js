(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const pageTitles = {
        home: 'Community',
        bills: 'Bills & payments',
        create: 'Create a post',
        alerts: 'Alerts',
        profile: 'My profile',
        admin: 'HOA management'
    };

    const showPage = (name) => {
        const target = document.getElementById(`page-${name}`);
        if (!target) return;
        document.querySelectorAll('.page-view').forEach((page) => {
            const active = page === target;
            page.classList.toggle('hidden', !active);
            page.setAttribute('aria-hidden', String(!active));
        });
        document.querySelectorAll('[data-page]').forEach((item) => {
            item.classList.toggle('active', item.dataset.page === name);
        });
        const title = document.getElementById('page-title');
        if (title) title.textContent = pageTitles[name] || 'Community';
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    document.querySelectorAll('[data-page]').forEach((item) => {
        item.addEventListener('click', () => showPage(item.dataset.page));
    });

    const toast = (message) => {
        const element = document.getElementById('toast');
        if (!element) return;
        element.textContent = message;
        element.classList.add('visible');
        window.clearTimeout(toast.timer);
        toast.timer = window.setTimeout(() => element.classList.remove('visible'), 3200);
    };

    const request = async (action, values = {}) => {
        const body = new URLSearchParams({ ...values, csrf_token: csrf });
        const response = await fetch(`index.php?action=${encodeURIComponent(action)}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'X-CSRF-Token': csrf,
                'Accept': 'application/json'
            },
            body
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error(data.message || data.error || 'The request could not be completed.');
        }
        return data;
    };

    document.querySelectorAll('[data-feed-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            document.querySelectorAll('[data-feed-filter]').forEach((filter) => {
                filter.classList.toggle('selected', filter === button);
                filter.setAttribute('aria-pressed', String(filter === button));
            });
            const posts = document.querySelectorAll('.post-card[data-category]');
            let visible = 0;
            posts.forEach((post) => {
                const matches = button.dataset.feedFilter === 'all'
                    || post.dataset.category === button.dataset.feedFilter;
                post.classList.toggle('hidden', !matches);
                if (matches) visible++;
            });
            document.getElementById('empty-feed')?.classList.toggle('hidden', posts.length !== 0);
            document.getElementById('filtered-empty-feed')?.classList.toggle('hidden', posts.length === 0 || visible !== 0);
            const menu = button.closest('.feed-filter-menu');
            if (menu) {
                const summary = menu.querySelector('summary');
                summary?.setAttribute('aria-label', `Filter community posts. Current filter: ${button.dataset.feedLabel}.`);
                menu.open = false;
                summary?.focus();
            }
        });
    });

    // Keep only one post's comment thread open at a time.
    document.getElementById('post-list')?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-comment]');
        if (!button) return;
        const expanded = button.getAttribute('aria-expanded') !== 'true';
        document.querySelectorAll('#post-list [data-comment]').forEach((otherButton) => {
            const isOpen = otherButton === button && expanded;
            otherButton.setAttribute('aria-expanded', String(isOpen));
            const thread = document.getElementById(otherButton.getAttribute('aria-controls'));
            thread?.classList.toggle('hidden', !isOpen);
        });
    });

    // Community comments: submit a reply without refreshing the page.
    document.querySelectorAll('[data-comment-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const input = form.elements.namedItem('body');
            if (!input) return;
            const body = input.value.trim();
            if (!body) return;
            try {
                const result = await request('comment', {
                    post_id: form.dataset.postId,
                    body
                });
                const comment = document.createElement('div');
                comment.className = 'comment-item';
                const author = document.createElement('strong');
                author.textContent = result.full_name;
                const text = document.createElement('span');
                text.textContent = result.body;
                const content = document.createElement('p');
                content.append(author, text);
                comment.append(content);
                form.before(comment);
                input.value = '';
                const count = form.closest('.comment-thread')
                    ?.previousElementSibling?.querySelector('.comment-count');
                if (count) count.textContent = String(Number(count.textContent || 0) + 1);
                toast('Comment added.');
            } catch (error) {
                toast(error.message);
            }
        });
    });

    // Post management: confirm archiving before submitting the form.
    document.querySelectorAll('[data-archive-post]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm('Archive this post? It will be hidden from the feed but not deleted.')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-comment]').forEach((button) => {
        button.addEventListener('click', () => {
            const thread = document.getElementById(button.getAttribute('aria-controls'));
            if (!thread) return;
            const expanded = button.getAttribute('aria-expanded') !== 'true';
            button.setAttribute('aria-expanded', String(expanded));
            thread.classList.toggle('hidden', !expanded);
        });
    });

    document.querySelectorAll('[data-comment-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const input = form.elements.namedItem('body');
            const body = input.value.trim();
            if (!body) return;
            try {
                const result = await request('comment', {
                    post_id: form.dataset.postId,
                    body
                });
                const comment = document.createElement('div');
                comment.className = 'comment-item';
                const author = document.createElement('strong');
                author.textContent = result.full_name;
                const text = document.createElement('span');
                text.textContent = result.body;
                const content = document.createElement('p');
                content.append(author, text);
                comment.append(content);
                form.before(comment);
                input.value = '';
                const count = form.closest('.comment-thread')
                    ?.previousElementSibling?.querySelector('.comment-count');
                if (count) count.textContent = Number(count.textContent || 0) + 1;
                toast('Comment added.');
            } catch (error) {
                toast(error.message);
            }
        });
    });

    document.querySelectorAll('[data-reaction]').forEach((button) => {
        button.addEventListener('click', async () => {
            try {
                const reactionType = button.dataset.reaction || 'upvote';
                const postId = button.dataset.postId;
                const result = await request('reaction', {
                    post_id: postId,
                    type: reactionType
                });

                const postCard = button.closest('.post-card');
                const upvoteBtn = postCard?.querySelector('[data-reaction="upvote"]') || button;
                const downvoteBtn = postCard?.querySelector('[data-reaction="downvote"]');

                if (upvoteBtn) {
                    const isUpvoted = result.userReaction === 'upvote';
                    upvoteBtn.classList.toggle('liked', isUpvoted);
                    upvoteBtn.setAttribute('aria-pressed', String(isUpvoted));
                    const upCount = upvoteBtn.querySelector('.like-count');
                    if (upCount && result.upvotes !== undefined) {
                        upCount.textContent = result.upvotes;
                    } else if (upCount && result.count !== undefined) {
                        upCount.textContent = result.count;
                    }
                }

                if (downvoteBtn) {
                    const isDownvoted = result.userReaction === 'downvote';
                    downvoteBtn.classList.toggle('disliked', isDownvoted);
                    downvoteBtn.setAttribute('aria-pressed', String(isDownvoted));
                    const downCount = downvoteBtn.querySelector('.dislike-count');
                    if (downCount && result.downvotes !== undefined) {
                        downCount.textContent = result.downvotes;
                    }
                }
            } catch (error) {
                toast(error.message);
            }
        });
    });

    const updateUnreadCount = (difference) => {
        ['nav-alert-count', 'mobile-alert-count', 'topbar-alert-count', 'popup-alert-count'].forEach((id) => {
            const badge = document.getElementById(id);
            if (!badge) return;
            const current = Number(badge.textContent.replace(/\D/g, '') || 0);
            const value = Math.max(0, current + difference);
            badge.textContent = id === 'popup-alert-count' ? `${value} new` : String(value);
            badge.classList.toggle('hidden', value === 0);
        });
    };

    document.querySelectorAll('[data-notification-id]').forEach((notification) => {
        notification.dataset.read = notification.classList.contains('unread') ? '0' : '1';
        notification.addEventListener('click', async () => {
            if (notification.dataset.read === '1') return;
            try {
                await request('notification-read', {
                    notification_id: notification.dataset.notificationId
                });
                notification.dataset.read = '1';
                notification.classList.remove('unread');
                notification.querySelector('.unread-dot')?.remove();
                updateUnreadCount(-1);
            } catch (error) {
                toast(error.message);
            }
        });
    });

    document.querySelectorAll('[data-mark-all-read]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            try {
                await request('notification-read');
                document.querySelectorAll('[data-notification-id]').forEach((notification) => {
                    notification.dataset.read = '1';
                    notification.classList.remove('unread');
                    notification.querySelector('.unread-dot')?.remove();
                });
                ['nav-alert-count', 'mobile-alert-count', 'topbar-alert-count', 'popup-alert-count'].forEach((id) => {
                    const badge = document.getElementById(id);
                    if (!badge) return;
                    badge.textContent = id === 'popup-alert-count' ? '0 new' : '0';
                    badge.classList.add('hidden');
                });
                toast('All notifications marked as read.');
            } catch (error) {
                toast(error.message);
            }
        });
    });

    document.querySelectorAll('[data-bill-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            document.querySelectorAll('[data-bill-filter]').forEach((filter) => {
                filter.classList.toggle('selected', filter === button);
                filter.setAttribute('aria-pressed', String(filter === button));
            });
            let visible = 0;
            document.querySelectorAll('.bill-card[data-status]').forEach((bill) => {
                const matches = bill.dataset.status === button.dataset.billFilter;
                bill.classList.toggle('hidden', !matches);
                if (matches) visible++;
            });
            document.getElementById('filtered-empty-bills')?.classList.toggle('hidden', visible !== 0);
        });
    });

    const dialog = document.getElementById('payment-dialog');
    document.querySelectorAll('[data-fee-id]').forEach((button) => {
        button.addEventListener('click', () => {
            const feeId = document.getElementById('proof-fee-id');
            const label = document.getElementById('selected-bill-label');
            if (feeId) feeId.value = button.dataset.feeId;
            if (label) label.textContent = `${button.dataset.feeTitle} · ₱${button.dataset.feeAmount}`;
            dialog?.showModal();
        });
    });
    document.querySelector('[data-close-payment]')?.addEventListener('click', () => dialog?.close());
    document.getElementById('paymongo-checkout-button')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const feeId = document.getElementById('proof-fee-id')?.value;
        if (!feeId) {
            toast('Choose a bill first.');
            return;
        }
        button.disabled = true;
        try {
            const result = await request('paymongo-checkout', { fee_id: feeId });
            window.location.assign(result.checkout_url);
        } catch (error) {
            toast(error.message);
            button.disabled = false;
        }
    });
    dialog?.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });

    document.getElementById('history-toggle')?.addEventListener('click', () => {
        const history = document.getElementById('payment-history');
        const visible = history?.classList.toggle('hidden') === false;
        const button = document.getElementById('history-toggle');
        if (button) button.innerHTML = visible ? 'Hide history <span aria-hidden="true">↑</span>' : 'Payment history <span aria-hidden="true">→</span>';
    });

    const bellBtn = document.getElementById('notification-bell-btn');
    const backdrop = document.getElementById('notification-backdrop');
    const closeBtn = document.getElementById('notification-close-btn');

    const openNotifications = () => {
        if (!backdrop) return;
        backdrop.classList.remove('hidden');
        backdrop.setAttribute('aria-hidden', 'false');
        bellBtn?.setAttribute('aria-expanded', 'true');
    };

    const closeNotifications = () => {
        if (!backdrop) return;
        backdrop.classList.add('hidden');
        backdrop.setAttribute('aria-hidden', 'true');
        bellBtn?.setAttribute('aria-expanded', 'false');
    };

    const toggleNotifications = () => {
        if (!backdrop) return;
        if (backdrop.classList.contains('hidden')) {
            openNotifications();
        } else {
            closeNotifications();
        }
    };

    bellBtn?.addEventListener('click', (event) => {
        event.stopPropagation();
        toggleNotifications();
    });

    closeBtn?.addEventListener('click', closeNotifications);

    backdrop?.addEventListener('click', (event) => {
        if (event.target === backdrop) {
            closeNotifications();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && backdrop && !backdrop.classList.contains('hidden')) {
            closeNotifications();
        }
    });

    const mapCanvas = document.getElementById('subdivision-map-canvas');
    const mapSelection = document.getElementById('map-selection');
    let mapScale = 1;

    if (mapCanvas) {
        fetch('Assets/SDP GSH WITHOUT HOUSE ORIENTATION.svg')
            .then((response) => {
                if (!response.ok) throw new Error('The subdivision plan could not be loaded.');
                return response.text();
            })
            .then((source) => {
                const documentSvg = new DOMParser().parseFromString(source, 'image/svg+xml');
                documentSvg.querySelectorAll('metadata, manifest').forEach((node) => node.remove());
                const svg = document.importNode(documentSvg.documentElement, true);
                svg.setAttribute('role', 'img');
                svg.setAttribute('aria-label', 'Interactive Greenside subdivision plan');
                mapCanvas.replaceChildren(svg);

                const applyMapScale = () => {
                    svg.style.transform = `scale(${mapScale})`;
                    svg.style.width = `${1191 * mapScale}px`;
                    svg.style.height = `${842 * mapScale}px`;
                };

                document.getElementById('map-zoom-in')?.addEventListener('click', () => {
                    mapScale = Math.min(2.5, +(mapScale + 0.25).toFixed(2));
                    applyMapScale();
                });
                document.getElementById('map-zoom-out')?.addEventListener('click', () => {
                    mapScale = Math.max(0.5, +(mapScale - 0.25).toFixed(2));
                    applyMapScale();
                });
                document.getElementById('map-zoom-reset')?.addEventListener('click', () => {
                    mapScale = 1;
                    applyMapScale();
                    mapCanvas.scrollTo({ left: 0, top: 0, behavior: 'smooth' });
                });

                svg.addEventListener('click', (event) => {
                    const point = svg.createSVGPoint();
                    point.x = event.clientX;
                    point.y = event.clientY;
                    const svgPoint = point.matrixTransform(svg.getScreenCTM()?.inverse());
                    svg.querySelectorAll('.map-selected').forEach((item) => item.classList.remove('map-selected'));
                    const target = event.target.closest?.('path, use, g');
                    if (target && target.tagName !== 'g') target.classList.add('map-selected');
                    mapCanvas.classList.add('is-selected');
                    if (mapSelection) {
                        mapSelection.textContent = `Selected position: X ${Math.round(svgPoint.x)}, Y ${Math.round(svgPoint.y)} · Map zoom ${Math.round(mapScale * 100)}%`;
                    }
                });
            })
            .catch((error) => {
                mapCanvas.innerHTML = `<p class="map-loading">${error.message}</p>`;
            });
    }
})();
