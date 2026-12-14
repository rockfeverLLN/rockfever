// Photo viewer of the gallery (src/Photos/views/index.twig): opens a photo full screen, goes to the previous or
// next one (arrows, keyboard, swipe), downloads it, and sends a deletion request without leaving the page.
// Without this script, each photo is a plain link to the file.
(function () {
    // Row-major masonry: places each photo left to right into the shortest column using its known dimensions,
    // keeping mixed landscape and portrait photos tightly packed with no layout shift as images load
    var grid = document.querySelector('.photos-grid');
    if (grid) {
        var tiles = Array.prototype.slice.call(grid.querySelectorAll('.photos-tile'));
        var ratios = tiles.map(function (tile) {
            var img = tile.querySelector('img');
            var w = img ? parseFloat(img.getAttribute('width')) : 0;
            var h = img ? parseFloat(img.getAttribute('height')) : 0;
            return (w > 0 && h > 0) ? h / w : 2 / 3;
        });
        var lastKey = '';

        function layout() {
            var width = grid.clientWidth;
            if (!width || !tiles.length) {
                return;
            }
            var style = getComputedStyle(grid);
            var cols = Math.max(1, parseInt(style.getPropertyValue('--cols'), 10) || 4);
            var gap = parseFloat(style.getPropertyValue('--gap')) || 0;
            var key = width + ':' + cols + ':' + gap;
            if (key === lastKey) {
                return;
            }
            lastKey = key;
            var colWidth = (width - gap * (cols - 1)) / cols;
            var heights = [];
            for (var c = 0; c < cols; c++) {
                heights.push(0);
            }
            for (var i = 0; i < tiles.length; i++) {
                var col = 0;
                for (var j = 1; j < cols; j++) {
                    if (heights[j] < heights[col] - 0.5) {
                        col = j;
                    }
                }
                var tile = tiles[i];
                var tileHeight = colWidth * ratios[i];
                tile.style.width = colWidth + 'px';
                tile.style.left = (col * (colWidth + gap)) + 'px';
                tile.style.top = heights[col] + 'px';
                heights[col] += tileHeight + gap;
            }
            var maxHeight = Math.max.apply(null, heights);
            grid.style.height = Math.max(0, maxHeight - gap) + 'px';
            grid.classList.add('is-masonry');
        }

        layout();
        if (window.ResizeObserver) {
            new ResizeObserver(layout).observe(grid);
        } else {
            window.addEventListener('resize', layout);
        }
    }

    // The album's photos that aren't near the screen yet have no address (album.twig): they get it as they come near
    var waiting = Array.prototype.slice.call(document.querySelectorAll('.photos-tile img[data-src]'));
    function load(photo) {
        photo.srcset = photo.dataset.srcset;
        photo.src = photo.dataset.src;
        photo.removeAttribute('data-srcset');
        photo.removeAttribute('data-src');
    }
    if (window.IntersectionObserver) {
        var near = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    near.unobserve(entry.target);
                    load(entry.target);
                }
            });
        }, {rootMargin: '1000px 0px'});
        waiting.forEach(function (photo) {
            near.observe(photo);
        });
    } else {
        waiting.forEach(load);
    }

    var viewer = document.getElementById('photos-viewer');
    var links = Array.prototype.slice.call(document.querySelectorAll('.photos-tile > a[data-large]'));
    if (!viewer || !links.length || typeof viewer.showModal !== 'function') {
        return;
    }
    var image = viewer.querySelector('.photos-viewer-image');
    var count = viewer.querySelector('.photos-viewer-count');
    var download = viewer.querySelector('[data-viewer="download"]');
    var prev = viewer.querySelector('[data-viewer="prev"]');
    var next = viewer.querySelector('[data-viewer="next"]');
    var form = viewer.querySelector('.photos-request');
    var message = form.querySelector('.photos-request-message');
    var submit = form.querySelector('[type="submit"]');
    var cancel = form.querySelector('[data-viewer="cancel"]');
    var current = 0;

    function show(index) {
        current = Math.max(0, Math.min(links.length - 1, index));
        var link = links[current];
        image.classList.add('is-loading');
        image.src = link.dataset.large;
        // What the photo shows, when the team described it (admin > Photos), else where it is in the album
        image.alt = link.dataset.description || 'Photo ' + (current + 1) + ' sur ' + links.length;
        count.textContent = (current + 1) + ' / ' + links.length;
        download.href = link.dataset.download;
        prev.disabled = current === 0;
        next.disabled = current === links.length - 1;
        closeRequest();
        // The next photos are ready when asked for
        [current - 1, current + 1].forEach(function (i) {
            if (links[i]) {
                new Image().src = links[i].dataset.large;
            }
        });
    }

    function open(index) {
        viewer.showModal();
        show(index);
    }

    function openRequest() {
        form.action = links[current].dataset.request;
        form.hidden = false;
        viewer.setAttribute('closedby', 'closerequest');
        message.textContent = '';
        message.className = 'photos-request-message';
        submit.hidden = false;
        submit.disabled = false;
        cancel.textContent = 'Annuler';
        form.querySelector('input[name="name"]').focus();
    }

    function closeRequest() {
        form.hidden = true;
        viewer.setAttribute('closedby', 'any');
    }

    image.addEventListener('load', function () {
        image.classList.remove('is-loading');
    });

    links.forEach(function (link, index) {
        link.addEventListener('click', function (event) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) {
                return;
            }
            event.preventDefault();
            open(index);
        });
    });

    viewer.addEventListener('close', function () {
        image.removeAttribute('src');
    });

    viewer.addEventListener('click', function (event) {
        var button = event.target.closest('[data-viewer]');
        var action = button && button.dataset.viewer;
        if (action === 'close') {
            viewer.close();
        } else if (action === 'prev') {
            show(current - 1);
        } else if (action === 'next') {
            show(current + 1);
        } else if (action === 'request') {
            form.hidden ? openRequest() : closeRequest();
        } else if (action === 'cancel') {
            closeRequest();
        } else if (event.target.classList.contains('photos-viewer-stage') && form.hidden) {
            // A click beside the photo closes it
            viewer.close();
        }
    });

    viewer.addEventListener('keydown', function (event) {
        if (!form.hidden) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeRequest();
            }
            return;
        }
        if (event.key === 'ArrowLeft') {
            show(current - 1);
        } else if (event.key === 'ArrowRight') {
            show(current + 1);
        }
    });

    // Swipe left or right on phones
    var touchX = null;
    var touchY = null;
    var stage = viewer.querySelector('.photos-viewer-stage');
    stage.addEventListener('touchstart', function (event) {
        if (event.touches.length === 1) {
            touchX = event.touches[0].clientX;
            touchY = event.touches[0].clientY;
        } else {
            touchX = null;
        }
    }, {passive: true});
    stage.addEventListener('touchend', function (event) {
        if (touchX === null || !form.hidden) {
            return;
        }
        var dx = event.changedTouches[0].clientX - touchX;
        var dy = event.changedTouches[0].clientY - touchY;
        touchX = null;
        if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) {
            show(current + (dx < 0 ? 1 : -1));
        }
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        submit.disabled = true;
        message.className = 'photos-request-message';
        message.textContent = 'Envoi…';
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {'Accept': 'application/json'},
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            message.textContent = data.message;
            message.classList.add(data.ok ? 'is-success' : 'is-error');
            if (data.ok) {
                form.reset();
                submit.hidden = true;
                cancel.textContent = 'Fermer';
            } else {
                submit.disabled = false;
            }
        }).catch(function () {
            message.textContent = 'La demande n\'a pas pu être envoyée. Réessaie, ou écris-nous via la page Contact.';
            message.classList.add('is-error');
            submit.disabled = false;
        });
    });
})();
