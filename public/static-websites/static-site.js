(() => {
    const root = document.documentElement
    const siteRoot = (document.currentScript?.dataset.root ?? '').replace(/\/$/, '')

    const sitePath = href => {
        try {
            const url = new URL(href, location.href)
            if (url.origin !== location.origin || !url.pathname.startsWith(siteRoot)) {
                return null
            }
            return url.pathname.slice(siteRoot.length).replace(/\/$/, '') || '/'
        } catch {
            return null
        }
    }

    const markCurrentNavigation = () => {
        const current = sitePath(location.href)
        const links = [...document.querySelectorAll('.header-nav-item > a[href], .header-nav-folder-item > a[href], .header-menu-nav-item > a[href]')]
            .map(link => ({ link, path: sitePath(link.getAttribute('href')) }))
            .filter(({ link }) => !link.matches('[data-folder-id], [data-action], .user-accounts-text-link, .header-skip-link'))
            .filter(({ path }) => path && (path === current || (path !== '/' && current.startsWith(path + '/'))))
        const longest = Math.max(-1, ...links.map(({ path }) => path.length))

        links.filter(({ path }) => path.length === longest).forEach(({ link }) => {
            link.setAttribute('aria-current', 'page')
            link.closest('.header-nav-item')?.classList.add('header-nav-item--active')
            link.closest('.header-nav-folder-item')?.classList.add('header-nav-folder-item--active')
            link.closest('.header-menu-nav-item')?.classList.add('header-menu-nav-item--active')

            const folder = link.closest('.header-nav-item--folder')
            folder?.classList.add('header-nav-item--active')
            folder?.querySelector('.header-nav-folder-title')?.setAttribute('aria-current', 'true')

            const menuFolder = link.closest('.header-menu-nav-folder[data-folder]')
            if (menuFolder && menuFolder.dataset.folder !== 'root') {
                const folderLink = document.querySelector(`.header-menu [data-folder-id="${CSS.escape(menuFolder.dataset.folder)}"]`)
                folderLink?.setAttribute('aria-current', 'true')
                folderLink?.closest('.header-menu-nav-item')?.classList.add('header-menu-nav-item--active')
            }
        })
    }

    const layoutHeader = () => {
        const header = document.querySelector('.header')
        if (!header) {
            return
        }
        const height = header.offsetHeight + 'px'
        root.style.setProperty('--header-height', height)
        document.querySelectorAll('[data-static-header-offset]').forEach(element => {
            element.style.paddingTop = height
        })
    }

    const layoutScaledText = () => {
        document.querySelectorAll('.sqsrte-scaled-text-container').forEach(container => {
            const text = container.querySelector('.sqsrte-scaled-text')
            if (!text || !container.clientWidth) {
                return
            }
            const blocks = [...text.children]
            const savedWhiteSpace = blocks.map(block => block.style.whiteSpace)
            blocks.forEach(block => {
                block.style.whiteSpace = 'pre'
            })
            text.style.fontSize = '100px'
            const range = document.createRange()
            range.selectNodeContents(text)
            const width = Math.max(...[...range.getClientRects()].map(rect => rect.width), 0)
            blocks.forEach((block, index) => {
                block.style.whiteSpace = savedWhiteSpace[index]
            })
            if (width > 0) {
                text.style.fontSize = Math.floor(1000 * container.clientWidth / width) / 10 + 'px'
            }
        })
    }

    const layoutContainedImages = () => {
        document.querySelectorAll('.fluid-image-component-root').forEach(image => {
            const style = image.style
            const nativeRatio = parseFloat(style.getPropertyValue('--image-component-native-aspect-ratio'))
            if (style.getPropertyValue('--image-component-object-fit').trim() !== 'contain' || !nativeRatio) {
                return
            }
            const { width, height } = image.getBoundingClientRect()
            if (!width || !height) {
                return
            }
            if (nativeRatio > width / height) {
                style.setProperty('--image-component-container-width', '100%')
                style.setProperty('--image-component-container-height', width / nativeRatio + 'px')
            } else {
                style.setProperty('--image-component-container-height', '100%')
                style.setProperty('--image-component-container-width', height * nativeRatio + 'px')
            }
        })
    }

    const carousels = [...document.querySelectorAll('.user-items-list-carousel')].map(carousel => {
        const track = carousel.querySelector('.user-items-list-carousel__slides')
        const slides = [...carousel.querySelectorAll('.user-items-list-carousel__slide')]
        const isInfinite = carousel.dataset.isInfiniteEnabled === 'true'
        const state = { start: 0 }

        const layout = () => {
            if (!track || !slides.length) {
                return
            }
            const visible = getComputedStyle(track).gridTemplateColumns.split(' ').filter(Boolean).length || 1
            const gap = parseFloat(getComputedStyle(track).columnGap) || 0
            const step = slides[0].getBoundingClientRect().width + gap
            const count = slides.length
            slides.forEach((slide, index) => {
                let offset = index - state.start
                if (isInfinite) {
                    offset = ((offset % count) + count) % count
                    if (offset === count - 1 && count > visible + 1) {
                        offset = -1
                    }
                }
                const isNear = offset >= -1 && offset <= visible
                slide.style.transform = `translate3d(${isNear ? offset * step : -9999}px, 0px, 0px)`
            })
        }

        const move = direction => {
            const visible = getComputedStyle(track).gridTemplateColumns.split(' ').filter(Boolean).length || 1
            const last = Math.max(0, slides.length - visible)
            state.start = isInfinite ? (state.start + direction + slides.length) % slides.length : Math.min(last, Math.max(0, state.start + direction))
            layout()
        }

        carousel.querySelectorAll('.user-items-list-carousel__arrow-button--left, .mobile-arrow-button--left').forEach(button => button.addEventListener('click', () => move(-1)))
        carousel.querySelectorAll('.user-items-list-carousel__arrow-button--right, .mobile-arrow-button--right').forEach(button => button.addEventListener('click', () => move(1)))

        return layout
    })

    const icons = {
        previous: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        next: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        close: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        play: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg>',
    }

    const iconButton = (className, label, icon) => {
        const button = document.createElement('button')
        button.type = 'button'
        button.className = className
        button.setAttribute('aria-label', label)
        button.innerHTML = icon
        return button
    }

    const prefersReducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false
    const visibleTileVideos = new Set()

    const resumeTileVideos = () => visibleTileVideos.forEach(video => video.play().catch(() => {}))
    const pauseTileVideos = () => document.querySelectorAll('.aiku-video-carousel__tile video').forEach(video => video.pause())

    const lightbox = (() => {
        let dialog = null
        let player = null
        let link = null
        let videos = []
        let current = 0

        const show = index => {
            current = (index + videos.length) % videos.length
            const video = videos[current]
            player.poster = video.poster || ''
            player.src = video.src
            player.muted = false
            player.play().catch(() => {})
            dialog.setAttribute('aria-label', video.label || 'Video')
            const isInstagram = /^https:\/\/(www\.)?instagram\.com\//i.test(video.permalink || '')
            link.hidden = !isInstagram
            link.href = isInstagram ? video.permalink : '#'
            dialog.querySelectorAll('.aiku-video-lightbox__previous, .aiku-video-lightbox__next').forEach(button => {
                button.hidden = videos.length < 2
            })
        }

        const build = () => {
            dialog = document.createElement('dialog')
            dialog.className = 'aiku-video-lightbox'
            const frame = document.createElement('div')
            frame.className = 'aiku-video-lightbox__frame'
            player = document.createElement('video')
            player.controls = true
            player.playsInline = true
            player.setAttribute('playsinline', '')
            player.loop = true
            link = document.createElement('a')
            link.className = 'aiku-video-lightbox__link'
            link.target = '_blank'
            link.rel = 'noopener'
            link.textContent = 'View on Instagram'
            frame.append(player, link)

            const close = iconButton('aiku-video-lightbox__close', 'Close', icons.close)
            const previous = iconButton('aiku-video-lightbox__previous', 'Previous video', icons.previous)
            const next = iconButton('aiku-video-lightbox__next', 'Next video', icons.next)
            close.addEventListener('click', () => dialog.close())
            previous.addEventListener('click', () => show(current - 1))
            next.addEventListener('click', () => show(current + 1))

            dialog.append(frame, previous, next, close)
            dialog.addEventListener('click', event => {
                if (event.target === dialog) {
                    dialog.close()
                }
            })
            dialog.addEventListener('keydown', event => {
                if (videos.length > 1 && event.key === 'ArrowLeft') {
                    show(current - 1)
                } else if (videos.length > 1 && event.key === 'ArrowRight') {
                    show(current + 1)
                }
            })
            dialog.addEventListener('close', () => {
                player.pause()
                player.removeAttribute('src')
                player.load()
                root.classList.remove('aiku-video-lightbox-open')
                resumeTileVideos()
            })
            document.body.append(dialog)
        }

        return (carouselVideos, index) => {
            if (!dialog) {
                build()
            }
            videos = carouselVideos
            pauseTileVideos()
            root.classList.add('aiku-video-lightbox-open')
            if (!dialog.open) {
                dialog.showModal()
            }
            show(index)
        }
    })()

    const tileObserver = 'IntersectionObserver' in window ? new IntersectionObserver(entries => {
        entries.forEach(({ target, isIntersecting }) => {
            if (isIntersecting) {
                if (!target.getAttribute('src')) {
                    target.src = target.dataset.src
                }
                visibleTileVideos.add(target)
                if (!root.classList.contains('aiku-video-lightbox-open')) {
                    target.play().catch(() => {})
                }
            } else {
                visibleTileVideos.delete(target)
                target.pause()
            }
        })
    }, { threshold: 0.6 }) : null

    const videoCarousels = [...document.querySelectorAll('.aiku-video-carousel')].map(carousel => {
        const items = [...carousel.querySelectorAll('.aiku-video-carousel__item[data-aiku-video]')]
        if (!items.length) {
            return () => {}
        }

        const shouldAutoplay = carousel.dataset.autoplay !== 'false' && !prefersReducedMotion
        const viewport = document.createElement('div')
        viewport.className = 'aiku-video-carousel__viewport'
        const track = document.createElement('div')
        track.className = 'aiku-video-carousel__track'
        track.setAttribute('role', 'list')

        const videos = items.map((item, index) => {
            const image = item.querySelector('img')
            const video = {
                src: item.dataset.aikuVideo,
                poster: image?.getAttribute('src') || '',
                label: image?.getAttribute('alt') || item.querySelector('video')?.getAttribute('aria-label') || '',
                permalink: item.getAttribute('href') || '',
            }

            const slide = document.createElement('div')
            slide.className = 'aiku-video-carousel__slide'
            slide.setAttribute('role', 'listitem')
            const tile = document.createElement('button')
            tile.type = 'button'
            tile.className = 'aiku-video-carousel__tile'
            tile.setAttribute('aria-label', (video.label ? video.label + ': ' : '') + 'play with sound')
            const preview = document.createElement('video')
            preview.muted = true
            preview.defaultMuted = true
            preview.loop = true
            preview.playsInline = true
            preview.setAttribute('muted', '')
            preview.setAttribute('playsinline', '')
            preview.setAttribute('aria-hidden', 'true')
            preview.tabIndex = -1
            if (video.poster) {
                preview.poster = video.poster
                preview.preload = 'none'
                preview.dataset.src = video.src
            } else {
                preview.preload = 'metadata'
                preview.src = video.src + '#t=0.1'
                preview.dataset.src = video.src
            }
            const playIcon = document.createElement('span')
            playIcon.className = 'aiku-video-carousel__play'
            playIcon.innerHTML = icons.play
            tile.append(preview, playIcon)
            tile.addEventListener('click', () => lightbox(videos, index))
            slide.append(tile)
            track.append(slide)

            if (shouldAutoplay && tileObserver) {
                tileObserver.observe(preview)
            }

            return video
        })

        const previous = iconButton('aiku-video-carousel__arrow aiku-video-carousel__arrow--previous', 'Previous videos', icons.previous)
        const next = iconButton('aiku-video-carousel__arrow aiku-video-carousel__arrow--next', 'Next videos', icons.next)
        const step = () => (track.firstElementChild?.getBoundingClientRect().width ?? 0) + (parseFloat(getComputedStyle(track).columnGap) || 0)
        previous.addEventListener('click', () => viewport.scrollBy({ left: -step(), behavior: prefersReducedMotion ? 'auto' : 'smooth' }))
        next.addEventListener('click', () => viewport.scrollBy({ left: step(), behavior: prefersReducedMotion ? 'auto' : 'smooth' }))

        const updateArrows = () => {
            const last = viewport.scrollWidth - viewport.clientWidth
            previous.disabled = viewport.scrollLeft <= 1
            next.disabled = viewport.scrollLeft >= last - 1
            carousel.classList.toggle('aiku-video-carousel--scrollable', last > 1)
        }
        viewport.addEventListener('scroll', updateArrows, { passive: true })

        viewport.append(track)
        carousel.replaceChildren(viewport, previous, next)
        carousel.classList.add('aiku-video-carousel--ready')

        return () => {
            const width = window.innerWidth
            const perView = width < 640 ? carousel.dataset.perViewMobile || 2 : width < 1024 ? carousel.dataset.perViewTablet || 3 : carousel.dataset.perView || 4
            carousel.style.setProperty('--aiku-video-per-view', String(Math.max(1, parseInt(perView, 10) || 1)))
            updateArrows()
        }
    })

    const folders = () => [...document.querySelectorAll('.header-menu-nav-folder')]
    const rootFolder = () => folders().find(folder => !folder.dataset.folder || folder.dataset.folder === 'root') ?? folders()[0]

    const closeFolders = () => {
        folders().forEach(folder => folder.classList.remove('header-menu-nav-folder--open', 'header-menu-nav-folder--active'))
        rootFolder()?.classList.add('header-menu-nav-folder--active')
    }

    const setMenuOpen = isOpen => {
        document.body.classList.toggle('header--menu-open', isOpen)
        document.querySelectorAll('.header-burger-btn').forEach(button => button.classList.toggle('burger--active', isOpen))
        if (!isOpen) {
            closeFolders()
        }
    }

    document.querySelectorAll('.header-burger-btn').forEach(button => {
        button.addEventListener('click', () => setMenuOpen(!document.body.classList.contains('header--menu-open')))
    })

    document.querySelectorAll('.header-menu [data-folder-id]').forEach(link => {
        link.addEventListener('click', event => {
            const folder = document.querySelector(`.header-menu-nav-folder[data-folder="${CSS.escape(link.dataset.folderId)}"]`)
            if (!folder) {
                return
            }
            event.preventDefault()
            rootFolder()?.classList.add('header-menu-nav-folder--open')
            folder.classList.add('header-menu-nav-folder--active')
        })
    })

    document.querySelectorAll('.header-menu [data-action="back"]').forEach(link => {
        link.addEventListener('click', event => {
            event.preventDefault()
            closeFolders()
        })
    })

    document.querySelectorAll('.sqs-video-wrapper[data-html]').forEach(wrapper => {
        const overlay = wrapper.querySelector('.sqs-video-overlay')
        if (!overlay) {
            return
        }
        overlay.style.cursor = 'pointer'
        overlay.addEventListener('click', () => {
            const template = document.createElement('template')
            template.innerHTML = wrapper.dataset.html
            const frame = template.content.querySelector('iframe')
            if (!frame?.src) {
                return
            }
            const player = new URL(frame.src)
            player.searchParams.set('autoplay', '1')
            const embed = document.createElement('iframe')
            embed.src = player.href
            embed.title = frame.title || 'Video'
            embed.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture'
            embed.allowFullscreen = true
            embed.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;border:0'
            overlay.replaceWith(embed)
        })
    })

    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', event => {
            event.preventDefault()
            if (form.querySelector('.static-site-form-notice')) {
                return
            }
            const notice = document.createElement('p')
            notice.className = 'static-site-form-notice'
            notice.setAttribute('role', 'status')
            notice.textContent = form.dataset.error404 || 'This form has not been configured yet.'
            form.appendChild(notice)
        })
    })

    document.querySelectorAll('.accordion-item__click-target').forEach(button => {
        button.addEventListener('click', () => {
            const isOpen = button.getAttribute('aria-expanded') !== 'true'
            const item = button.closest('.accordion-item')
            button.setAttribute('aria-expanded', String(isOpen))
            if (isOpen) {
                item?.setAttribute('data-is-open', 'true')
            } else {
                item?.removeAttribute('data-is-open')
            }
            document.getElementById(button.getAttribute('aria-controls') ?? '')?.classList.toggle('accordion-item__dropdown--open', isOpen)
        })
    })

    const layout = () => {
        layoutHeader()
        layoutScaledText()
        layoutContainedImages()
        carousels.forEach(layoutCarousel => layoutCarousel())
        videoCarousels.forEach(layoutVideoCarousel => layoutVideoCarousel())
    }

    markCurrentNavigation()
    layout()
    document.fonts?.ready.then(layout)
    window.addEventListener('load', layout)
    window.addEventListener('resize', layout)
})()
