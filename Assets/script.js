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

    const updateAdminSubnav = (isAdminPage) => {
        const adminSubnav = document.getElementById('admin-subnav');
        const adminNavButton = document.querySelector('.admin-nav-group [data-page="admin"]');
        if (!adminSubnav || !adminNavButton) return;

        const isExpanded = isAdminPage && window.matchMedia('(min-width: 821px)').matches;
        adminSubnav.classList.toggle('hidden', !isExpanded);
        adminSubnav.setAttribute('aria-hidden', String(!isExpanded));
        adminNavButton.setAttribute('aria-expanded', String(isExpanded));
    };

    const updatePageUrl = (name) => {
        const url = new URL(window.location.href);
        const currentPage = url.searchParams.get('page') || 'home';
        if (currentPage === name) return;

        url.searchParams.set('page', name);
        if (name !== 'bills') url.searchParams.delete('fee');
        if (name === 'admin') {
            url.searchParams.set('section', currentPage === 'admin'
                ? (url.searchParams.get('section') || 'overview')
                : 'overview');
        } else {
            url.searchParams.delete('section');
        }
        window.history.pushState({ page: name }, '', url);
    };

    const showPage = (name, updateUrl = true) => {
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
        updateAdminSubnav(name === 'admin');
        if (updateUrl) updatePageUrl(name);
        const title = document.getElementById('page-title');
        if (title) title.textContent = pageTitles[name] || 'Community';
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    document.querySelectorAll('[data-page]').forEach((item) => {
        item.addEventListener('click', () => showPage(item.dataset.page));
    });
    window.addEventListener('popstate', () => {
        const name = new URL(window.location.href).searchParams.get('page') || 'home';
        showPage(document.getElementById(`page-${name}`) ? name : 'home', false);
    });
    updateAdminSubnav(!document.getElementById('page-admin')?.classList.contains('hidden'));
    window.addEventListener('resize', () => {
        updateAdminSubnav(!document.getElementById('page-admin')?.classList.contains('hidden'));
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

    const reportTablist = document.querySelector('[data-admin-report-tabs]');
    if (reportTablist) {
        const reportTabs = Array.from(reportTablist.querySelectorAll('[role="tab"]'));
        const selectReportTab = (selectedTab, focus = false) => {
            const panelId = selectedTab.getAttribute('aria-controls');
            reportTabs.forEach((tab) => {
                const active = tab === selectedTab;
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
            });
            document.querySelectorAll('[data-report-panel]').forEach((panel) => {
                panel.hidden = panel.id !== panelId;
            });
            if (focus) selectedTab.focus();
        };

        reportTablist.addEventListener('click', (event) => {
            const tab = event.target.closest('[role="tab"]');
            if (tab && reportTabs.includes(tab)) selectReportTab(tab);
        });
        reportTablist.addEventListener('keydown', (event) => {
            const currentTab = event.target.closest('[role="tab"]');
            const currentIndex = reportTabs.indexOf(currentTab);
            if (currentIndex === -1) return;

            let nextIndex = currentIndex;
            if (event.key === 'ArrowRight') nextIndex = (currentIndex + 1) % reportTabs.length;
            else if (event.key === 'ArrowLeft') nextIndex = (currentIndex - 1 + reportTabs.length) % reportTabs.length;
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = reportTabs.length - 1;
            else return;

            event.preventDefault();
            selectReportTab(reportTabs[nextIndex], true);
        });
    }

    const announcementAudienceSelect = document.querySelector('[data-announcement-audience]');
    const announcementBlockField = document.querySelector('[data-audience-block]');
    const announcementBlockSelect = document.getElementById('announcement-block');
    const announcementActionSelect = document.querySelector('[data-announcement-action]');
    const announcementDeadlineInput = document.querySelector('[data-announcement-deadline]');
    const updateAnnouncementAudienceFields = () => {
        const needsBlock = announcementAudienceSelect?.value === 'block';
        if (announcementBlockField) announcementBlockField.hidden = !needsBlock;
        if (announcementBlockSelect) {
            announcementBlockSelect.disabled = !needsBlock;
            announcementBlockSelect.required = Boolean(needsBlock);
        }
    };
    const updateAnnouncementActionFields = () => {
        if (announcementDeadlineInput) {
            announcementDeadlineInput.required = announcementActionSelect?.value !== 'none';
        }
    };
    announcementAudienceSelect?.addEventListener('change', updateAnnouncementAudienceFields);
    announcementActionSelect?.addEventListener('change', updateAnnouncementActionFields);
    updateAnnouncementAudienceFields();
    updateAnnouncementActionFields();

    const postList = document.getElementById('post-list');
    const postDialog = document.getElementById('post-detail-dialog');
    const postDialogContent = document.getElementById('post-detail-content');
    const managementDialog = document.getElementById('post-management-dialog');
    const managementDialogContent = document.getElementById('post-management-dialog-content');
    const managementPostTitle = document.getElementById('post-management-post-title');
    let expandedPost = null;
    let postPlaceholder = null;
    let managedPostDetails = null;
    let managementPlaceholder = null;
    let managementReturnFocus = null;

    const openPostDetails = (postCard) => {
        if (!postDialog || !postDialogContent || !postCard || postDialog.open) return;

        postPlaceholder = document.createComment('post-card-placeholder');
        postCard.before(postPlaceholder);
        expandedPost = postCard;
        postCard.classList.add('post-card-expanded');
        const closeButton = postCard.querySelector('[data-post-close]');
        if (closeButton) closeButton.hidden = false;
        const title = postCard.querySelector('h3')?.textContent?.trim();
        if (title) postDialog.setAttribute('aria-label', `Post details: ${title}`);
        postDialogContent.append(postCard);
        postDialog.showModal();
        closeButton?.focus();
    };

    const closePostDetails = () => {
        if (!postDialog?.open || !expandedPost) return;

        const postCard = expandedPost;
        postCard.querySelectorAll('[data-comment][aria-expanded="true"]').forEach((button) => {
            button.setAttribute('aria-expanded', 'false');
            document.getElementById(button.getAttribute('aria-controls'))?.classList.add('hidden');
        });
        postCard.querySelectorAll('.post-management[open]').forEach((menu) => { menu.open = false; });
        const closeButton = postCard.querySelector('[data-post-close]');
        if (closeButton) closeButton.hidden = true;
        postCard.classList.remove('post-card-expanded');
        if (postPlaceholder?.parentNode) postPlaceholder.replaceWith(postCard);
        postDialog.close();
        expandedPost = null;
        postPlaceholder = null;
        postCard.focus();
    };

    const openPostManagement = (details) => {
        if (!managementDialog || !managementDialogContent || !details || managementDialog.open) return;

        const postCard = details.closest('.post-card');
        managementPlaceholder = document.createComment('post-management-placeholder');
        details.before(managementPlaceholder);
        managedPostDetails = details;
        managementReturnFocus = details.querySelector('summary');
        details.open = true;
        if (managementPostTitle) managementPostTitle.textContent = postCard?.querySelector('h3')?.textContent?.trim() || '';
        managementDialogContent.append(details);
        managementDialog.showModal();
        managementDialog.querySelector('[data-manage-post-close]')?.focus();
    };

    const closePostManagement = () => {
        if (!managementDialog?.open || !managedPostDetails) return;

        const details = managedPostDetails;
        details.open = false;
        if (managementPlaceholder?.parentNode) managementPlaceholder.replaceWith(details);
        managementDialog.close();
        managedPostDetails = null;
        managementPlaceholder = null;
        managementPostTitle?.replaceChildren();
        managementReturnFocus?.focus();
        managementReturnFocus = null;
    };

    postList?.addEventListener('click', (event) => {
        const postCard = event.target.closest('.post-card');
        if (!postCard) return;

        if (event.target.closest('[data-comment]')) {
            openPostDetails(postCard);
            return;
        }
        const managementSummary = event.target.closest('.post-management > summary');
        if (managementSummary) {
            event.preventDefault();
            openPostManagement(managementSummary.parentElement);
            return;
        }
        if (event.target.closest('button, a, input, textarea, select, summary, form')) return;
        openPostDetails(postCard);
    });
    postDialog?.addEventListener('click', (event) => {
        const managementSummary = event.target.closest('.post-management > summary');
        if (!managementSummary) return;
        event.preventDefault();
        openPostManagement(managementSummary.parentElement);
    });
    postList?.addEventListener('keydown', (event) => {
        const postCard = event.target.closest('.post-card');
        if (!postCard || event.target !== postCard || (event.key !== 'Enter' && event.key !== ' ')) return;
        event.preventDefault();
        openPostDetails(postCard);
    });
    postDialog?.addEventListener('click', (event) => {
        if (event.target === postDialog) closePostDetails();
    });
    postDialog?.addEventListener('cancel', (event) => {
        event.preventDefault();
        closePostDetails();
    });
    managementDialog?.addEventListener('click', (event) => {
        if (event.target === managementDialog || event.target.closest('[data-manage-post-close]')) {
            closePostManagement();
        }
    });
    managementDialog?.addEventListener('cancel', (event) => {
        event.preventDefault();
        closePostManagement();
    });
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-post-close]')) closePostDetails();
    });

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
        });
    });

    const linkedPostId = new URLSearchParams(window.location.search).get('post');
    const linkedPost = linkedPostId ? document.getElementById(`post-${linkedPostId}`) : null;
    if (linkedPost && postList?.contains(linkedPost)) {
        const categoryFilter = [...document.querySelectorAll('[data-feed-filter]')]
            .find((button) => button.dataset.feedFilter === linkedPost.dataset.category);
        (categoryFilter || document.querySelector('[data-feed-filter="all"]'))?.click();
        requestAnimationFrame(() => {
            linkedPost.scrollIntoView({ block: 'center' });
            openPostDetails(linkedPost);
        });
    }

    // Keep only one post's comment thread open at a time.
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-comment]');
        if (!button) return;
        const expanded = button.getAttribute('aria-expanded') !== 'true';
        document.querySelectorAll('#post-list [data-comment], #post-detail-content [data-comment]').forEach((otherButton) => {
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
        notification.addEventListener('click', async (event) => {
            const relatedLink = event.target.closest('a.alert-item-link');
            if (notification.dataset.read === '1') return;
            if (relatedLink) event.preventDefault();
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
            } finally {
                if (relatedLink) window.location.assign(relatedLink.href);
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
    const linkedFeeId = new URLSearchParams(window.location.search).get('fee');
    const linkedBill = linkedFeeId ? document.getElementById(`bill-${linkedFeeId}`) : null;
    if (linkedBill) {
        document.querySelector(`[data-bill-filter="${linkedBill.dataset.status}"]`)?.click();
        requestAnimationFrame(() => {
            linkedBill.scrollIntoView({ behavior: 'smooth', block: 'center' });
            linkedBill.querySelector('.bill-pay')?.click();
        });
    }
    document.querySelector('[data-close-payment]')?.addEventListener('click', () => dialog?.close());
    document.getElementById('demo-checkout-button')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const feeId = document.getElementById('proof-fee-id')?.value;
        if (!feeId) {
            toast('Choose a bill first.');
            return;
        }
        button.disabled = true;
        try {
            const result = await request('demo-payment', { fee_id: feeId });
            toast(`${result.message} Reference: ${result.reference_no}.`);
            dialog?.close();
            window.setTimeout(() => window.location.reload(), 1200);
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
        if (button) {
            button.setAttribute('aria-expanded', visible ? 'true' : 'false');
            button.innerHTML = visible ? 'Hide transaction history <span aria-hidden="true">↑</span>' : 'Transaction history <span aria-hidden="true">→</span>';
        }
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
        const mapData = async () => {
            const [mapResponse, housesResponse] = await Promise.all([
                fetch('Assets/greenside_map.html'),
                fetch('Assets/greenside_houses.csv')
            ]);
            if (!mapResponse.ok || !housesResponse.ok) {
                throw new Error('The subdivision plan or lot inventory could not be loaded.');
            }
            const [mapSource, housesSource] = await Promise.all([
                mapResponse.text(),
                housesResponse.text()
            ]);
            const mapDocument = new DOMParser().parseFromString(mapSource, 'text/html');
            const sourceSvg = mapDocument.querySelector('#wrap svg');
            const geometryMatch = mapSource.match(/const H=(\[[\s\S]*?\]),S=/);
            if (!sourceSvg || !geometryMatch) {
                throw new Error('The subdivision map asset is missing its plan geometry.');
            }

            const geometry = JSON.parse(geometryMatch[1]);
            const geometryByLot = new Map();
            geometry.forEach((lot) => {
                const key = `${lot.b}-${lot.l}`;
                if (!Number.isInteger(lot.b) || !Number.isInteger(lot.l)
                    || typeof lot.p !== 'string' || geometryByLot.has(key)) {
                    throw new Error('The subdivision map contains invalid lot geometry.');
                }
                geometryByLot.set(key, lot);
            });

            const rows = housesSource.trim().split(/\r?\n/);
            if (rows.shift() !== 'svg_id,block,lot') {
                throw new Error('The subdivision lot inventory has an invalid header.');
            }
            const inventory = rows.map((row) => {
                const [svgId, blockText, lotText] = row.split(',');
                const block = Number(blockText);
                const lot = Number(lotText);
                if (!Number.isInteger(block) || block < 1 || !Number.isInteger(lot) || lot < 1
                    || svgId !== `B${block}-L${lot}`) {
                    throw new Error('The subdivision lot inventory contains an invalid entry.');
                }
                return { svgId, block, lot };
            });
            if (new Set(inventory.map((lot) => lot.svgId)).size !== inventory.length
                || inventory.length !== geometryByLot.size) {
                throw new Error('The subdivision map and lot inventory do not match.');
            }

            const lotRecords = new Map(JSON.parse(mapCanvas.dataset.lots).map((lot) => [lot.svg_id, lot]));
            const svg = document.importNode(sourceSvg, true);
            svg.setAttribute('role', 'group');
            svg.setAttribute('aria-label', 'Greenside subdivision lots');
            svg.querySelectorAll('script, foreignObject').forEach((node) => node.remove());

            const mapLots = inventory.map((house) => {
                const shape = geometryByLot.get(`${house.block}-${house.lot}`);
                if (!shape) throw new Error(`The subdivision map is missing ${house.svgId}.`);
                const polygon = document.createElementNS(svg.namespaceURI, 'polygon');
                polygon.setAttribute('points', shape.p);
                polygon.setAttribute('role', 'button');
                polygon.setAttribute('tabindex', '0');
                polygon.setAttribute('aria-label', `Block ${house.block}, Lot ${house.lot}`);
                polygon.dataset.lotId = house.svgId;
                const record = lotRecords.get(house.svgId);
                if (record?.dues_status) polygon.classList.add(record.dues_status);
                const title = document.createElementNS(svg.namespaceURI, 'title');
                title.textContent = `Block ${house.block}, Lot ${house.lot}`;
                polygon.append(title);
                svg.append(polygon);
                return { ...house, polygon, record };
            });

            mapCanvas.replaceChildren(svg);

            let selectedLot = null;
            const selectionSummary = document.getElementById('map-selection-summary');
            const selectionUsers = document.getElementById('map-selection-users');
            const selectionDetails = document.getElementById('map-selection-details');
            const filterSummary = document.getElementById('map-filter-summary');
            const filters = {
                block: document.getElementById('map-filter-block'),
                occupancy: document.getElementById('map-filter-occupancy'),
                residents: document.getElementById('map-filter-residents'),
                dues: document.getElementById('map-filter-dues')
            };
            const filterControls = Object.values(filters).filter(Boolean);

            const showLot = (lot) => {
                svg.querySelector('.sel')?.classList.remove('sel');
                lot.polygon.classList.add('sel');
                selectedLot = lot;
                const record = lot.record;
                const occupancy = record?.occupancy_status
                    ? record.occupancy_status.replace('-', ' ')
                    : 'unknown';
                const dues = record?.dues_status || 'no demo dues data';
                const concerns = Number(record?.open_concerns || 0);
                const users = Array.isArray(record?.users) ? record.users : [];
                if (selectionDetails) {
                    const query = new URLSearchParams({ action: 'subdivision-lot', lot: lot.svgId });
                    selectionDetails.href = `index.php?${query.toString()}`;
                    selectionDetails.hidden = false;
                }
                if (selectionSummary) {
                    selectionSummary.textContent = `Block ${lot.block}, Lot ${lot.lot} · ${occupancy} · Dues: ${dues} · Open concerns: ${concerns} · ${users.length} resident account${users.length === 1 ? '' : 's'}`;
                }
                if (selectionUsers) {
                    selectionUsers.replaceChildren();
                    if (users.length === 0) {
                        const empty = document.createElement('li');
                        empty.textContent = 'No resident accounts are linked to this lot.';
                        selectionUsers.append(empty);
                    } else {
                        users.forEach((user) => {
                            const item = document.createElement('li');
                            const name = document.createElement('strong');
                            name.textContent = user.full_name;
                            const details = document.createElement('small');
                            const accountStatus = user.status.charAt(0).toUpperCase() + user.status.slice(1);
                            const occupancyType = user.occupancy_type === 'tenant' ? 'Tenant' : 'Homeowner';
                            details.textContent = `${user.email} · ${occupancyType} · ${accountStatus}`;
                            item.append(name, details);
                            selectionUsers.append(item);
                        });
                    }
                }
            };

            const clearSelection = (message) => {
                selectedLot?.polygon.classList.remove('sel');
                selectedLot = null;
                if (selectionSummary) selectionSummary.textContent = message;
                selectionUsers?.replaceChildren();
                if (selectionDetails) selectionDetails.hidden = true;
            };

            const applyMapFilters = () => {
                const matches = [];
                mapLots.forEach((lot) => {
                    const record = lot.record;
                    const users = Array.isArray(record?.users) ? record.users : [];
                    const accountFilter = filters.residents?.value || 'all';
                    const matchesResidents = accountFilter === 'all'
                        || (accountFilter === 'none' && users.length === 0)
                        || (accountFilter !== 'none' && users.some((user) => user.status === accountFilter));
                    const matchesDues = filters.dues?.value === 'all'
                        || (filters.dues?.value === 'none' && !record?.dues_status)
                        || record?.dues_status === filters.dues?.value;
                    const matchesBlock = filters.block?.value === 'all'
                        || Number(filters.block?.value) === lot.block;
                    const matchesOccupancy = filters.occupancy?.value === 'all'
                        || record?.occupancy_status === filters.occupancy?.value;
                    const visible = matchesBlock && matchesOccupancy && matchesResidents && matchesDues;
                    lot.polygon.classList.toggle('map-filtered-out', !visible);
                    lot.polygon.setAttribute('tabindex', visible ? '0' : '-1');
                    if (visible) matches.push(lot);
                });

                if (filterSummary) {
                    filterSummary.textContent = `Showing ${matches.length} of ${mapLots.length} lots`;
                }
                if (selectedLot && !matches.includes(selectedLot)) {
                    clearSelection('The selected lot is hidden by the current filters.');
                } else if (matches.length === 0) {
                    clearSelection('No lots match the current filters.');
                } else if (!selectedLot && selectionSummary) {
                    selectionSummary.textContent = 'Select a highlighted lot to view its linked resident accounts.';
                }
            };

            filterControls.forEach((filter) => filter.addEventListener('change', applyMapFilters));
            document.getElementById('map-filters-reset')?.addEventListener('click', () => {
                filterControls.forEach((filter) => { filter.value = 'all'; });
                clearSelection('Select a lot to view its linked resident accounts.');
                applyMapFilters();
            });

            svg.addEventListener('click', (event) => {
                const polygon = event.target.closest('polygon[data-lot-id]');
                const lot = mapLots.find((item) => item.svgId === polygon?.dataset.lotId);
                if (lot) {
                    const query = new URLSearchParams({ action: 'subdivision-lot', lot: lot.svgId });
                    window.location.assign(`index.php?${query.toString()}`);
                }
            });
            svg.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                const polygon = event.target.closest('polygon[data-lot-id]');
                const lot = mapLots.find((item) => item.svgId === polygon?.dataset.lotId);
                if (!lot) return;
                event.preventDefault();
                const query = new URLSearchParams({ action: 'subdivision-lot', lot: lot.svgId });
                window.location.assign(`index.php?${query.toString()}`);
            });

            const applyMapScale = () => {
                svg.style.width = mapScale === 1 ? '100%' : `${mapCanvas.clientWidth * mapScale}px`;
            };
            window.addEventListener('resize', applyMapScale);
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

            document.getElementById('map-lot-search-form')?.addEventListener('submit', (event) => {
                event.preventDefault();
                const query = document.getElementById('map-lot-search')?.value.trim() || '';
                const match = query.match(/(?:block\s*)?(\d+)\D+(?:lot\s*)?(\d+)/i);
                const lot = match && mapLots.find((item) =>
                    item.block === Number(match[1]) && item.lot === Number(match[2]));
                if (lot) {
                    filterControls.forEach((filter) => { filter.value = 'all'; });
                    applyMapFilters();
                    showLot(lot);
                    lot.polygon.scrollIntoView({ block: 'center', inline: 'center', behavior: 'smooth' });
                } else if (mapSelection) {
                    clearSelection('That block and lot was not found on the subdivision plan.');
                    if (selectionSummary) {
                        selectionSummary.textContent = 'That block and lot was not found on the subdivision plan.';
                    }
                }
            });
            applyMapFilters();
            applyMapScale();
        };

        mapData().catch((error) => {
            const message = document.createElement('p');
            message.className = 'map-loading';
            message.textContent = error.message;
            mapCanvas.replaceChildren(message);
        });
    }
})();
