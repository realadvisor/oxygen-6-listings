(function ($) {
  'use strict';

  let map, markers = [],
    markerClusterer;
  const mapEl = document.getElementById('map');
  let mapMoveTimeout = null;
  let isUpdatingFromMapMove = false;
  let currentInfoWindow = null;
  let mapContainer = document.querySelector('.map-container');
  let mapOriginalOffset = mapContainer ? mapContainer.offsetTop : 0;
  let mapOriginalWidth = mapContainer ? mapContainer.offsetWidth : 0;
  let pendingMarkerUpdate = null;

  // State variables for map events
  let isDragging = false;
  let isZooming = false;
  let hasViewportChanged = false;
  let lastUpdateTime = 0;
  let isScrolling = false;
  let scrollTimeout;
  let userInitiatedChange = false;
  let isViewportUpdatePending = false;
  let viewportUpdateTimeout = null;

  // Cache for markers and listings data
  let markersCache = new Map();
  let lastBounds = null;
  const VIEWPORT_UPDATE_DELAY = 500;

  // Add initialization state tracking near the top after other state variables
  let isInitialMapLoad = true;
  let hasInitializedMap = false;
  let hasInitializedMarkers = false;
  let hasSetInitialViewport = false;

  function getBoundsZoomLevel(bounds) {
    return Math.round(Math.log(360 / Math.abs(bounds.getNorthEast().lng() - bounds.getSouthWest().lng())) / Math.LN2);
  }

  function areBoundsSimilar(bounds1, bounds2) {
    if (!bounds1 || !bounds2) return false;

    const ne1 = bounds1.getNorthEast();
    const sw1 = bounds1.getSouthWest();
    const ne2 = bounds2.getNorthEast();
    const sw2 = bounds2.getSouthWest();

    const latThreshold = 0.000001; // About 100m
    const lngThreshold = 0.000001;

    return Math.abs(ne1.lat() - ne2.lat()) < latThreshold &&
           Math.abs(ne1.lng() - ne2.lng()) < lngThreshold &&
           Math.abs(sw1.lat() - sw2.lat()) < latThreshold &&
           Math.abs(sw1.lng() - sw2.lng()) < lngThreshold;
  }

  function showInfoWindow(marker, listings) {
    if (!marker || !listings) return;

    // Close the previously opened InfoWindow if it exists
    if (currentInfoWindow) {
      currentInfoWindow.close();
    }

    const content = markerListingsContainer(listings);
    const infowindow = new google.maps.InfoWindow({
      content: content,
      maxWidth: 300
    });

    // Store the new InfoWindow as the current one
    currentInfoWindow = infowindow;

    infowindow.open(map, marker);
    if (map) map.panTo(marker.getPosition());
  }

  function markerListingsContainer(listings) {
    if (!listings || !Array.isArray(listings)) return '';

    // Helper function to generate features array
    function getListingFeatures(listing) {
      const features = [];
      if (listing.property_type) {
        features.push(listing.property_type);
      }
      if (listing.features && listing.features.rooms) {
        features.push(`${listing.features.rooms} Rooms`);
      }
      if (listing.features && listing.features.living_surface) {
        features.push(`${listing.features.living_surface} m²`);
      }
      return features;
    }

    // Helper function to render a single listing
    function renderListing(listing, index = null) {
      const thumbnail = listing.thumbnail || '';
      const price = listing.price || '';
      const url = listing.url || '#';
      const location = listing.locality || '';
      const features = getListingFeatures(listing);

      // Get the separator from the container's dataset
      const separator = mapEl.dataset.featuresSeparator || 'line';
      let separatorChar = ' | '; // Default separator

      // Set the appropriate separator character
      switch (separator) {
        case 'dot':
          separatorChar = ' • ';
          break;
        case 'dash':
          separatorChar = ' - ';
          break;
        case 'slash':
          separatorChar = ' / ';
          break;
        case 'comma':
          separatorChar = ', ';
          break;
      }

      // Check if this specific listing is a rental property and format price accordingly
      const isRentalListing = listing.listing_type === 'rent';
      const priceDisplay = isRentalListing ? `${price} <span class="price-per-month">${window.listingsSearch?.price_per_month || '/ month'}</span>` : price;

      return `
        <a href="${url}" class="marker-listing" ${index !== null ? `data-index="${index}"` : ''} target="_blank">
          ${thumbnail ? `<img src="${thumbnail}" alt="${location}" class="marker-listing-image" loading="lazy">` : ''}
          <div class="listing-details">
            <div class="listing-location loading-overlay">
              ${location}
            </div>
            ${features.length > 0 ? `
              <div class="listing-meta loading-overlay">
                ${features.join(separatorChar)}
              </div>
            ` : ''}
            <div class="listing-price loading-overlay">
              ${priceDisplay}
            </div>
          </div>
        </a>
      `;
    }

    // Handle single listing
    if (listings.length === 1) {
      return renderListing(listings[0]);
    }

    // Handle multiple listings
    const listingsHtml = listings.map((listing, index) => renderListing(listing, index)).join('');

    // Create slider container with navigation
    const sliderHtml = `
      <div class="marker-listings-slider">
        <div class="marker-listings-track">
          ${listingsHtml}
        </div>
        ${listings.length > 1 ? `
          <button class="marker-nav prev" aria-label="Previous listing">&lt;</button>
          <button class="marker-nav next" aria-label="Next listing">&gt;</button>
          <div class="marker-dots">
            ${listings.map((_, i) => `<span class="marker-dot${i === 0 ? ' active' : ''}" data-index="${i}"></span>`).join('')}
          </div>
        ` : ''}
      </div>
    `;

    // Add event listeners after a short delay to ensure DOM is ready
    setTimeout(() => {
      const slider = document.querySelector('.marker-listings-slider');
      if (!slider) return;

      const track = slider.querySelector('.marker-listings-track');
      const prevBtn = slider.querySelector('.marker-nav.prev');
      const nextBtn = slider.querySelector('.marker-nav.next');
      const dots = slider.querySelectorAll('.marker-dot');
      let currentIndex = 0;
      let startX = 0;
      let currentTranslate = 0;
      let isDragging = false;

      function updateSlide(index) {
        currentIndex = index;
        const translateX = -index * 100;
        track.style.transform = `translateX(${translateX}%)`;

        // Update dots
        dots.forEach((dot, i) => {
          dot.classList.toggle('active', i === index);
        });

        // Update nav buttons
        if (prevBtn) prevBtn.style.opacity = index === 0 ? '0.5' : '1';
        if (nextBtn) nextBtn.style.opacity = index === listings.length - 1 ? '0.5' : '1';
      }

      // Touch events
      track.addEventListener('touchstart', (e) => {
        startX = e.touches[0].clientX;
        isDragging = true;
        currentTranslate = -currentIndex * 100;
      }, { passive: true });

      track.addEventListener('touchmove', (e) => {
        if (!isDragging) return;
        const currentX = e.touches[0].clientX;
        const diff = (currentX - startX) / slider.offsetWidth * 100;
        const translate = currentTranslate + diff;
        track.style.transform = `translateX(${translate}%)`;
      }, { passive: true });

      track.addEventListener('touchend', (e) => {
        isDragging = false;
        const currentX = e.changedTouches[0].clientX;
        const diff = currentX - startX;

        if (Math.abs(diff) > 50) { // Threshold for slide change
          if (diff > 0 && currentIndex > 0) {
            updateSlide(currentIndex - 1);
          } else if (diff < 0 && currentIndex < listings.length - 1) {
            updateSlide(currentIndex + 1);
          } else {
            updateSlide(currentIndex); // Reset to current slide
          }
        } else {
          updateSlide(currentIndex); // Reset to current slide
        }
      });

      // Navigation buttons
      if (prevBtn) {
        prevBtn.addEventListener('click', () => {
          if (currentIndex > 0) updateSlide(currentIndex - 1);
        });
      }

      if (nextBtn) {
        nextBtn.addEventListener('click', () => {
          if (currentIndex < listings.length - 1) updateSlide(currentIndex + 1);
        });
      }

      // Dot navigation
      dots.forEach((dot) => {
        dot.addEventListener('click', () => {
          const index = parseInt(dot.dataset.index);
          updateSlide(index);
        });
      });

      // Keyboard navigation
      document.addEventListener('keydown', (e) => {
        if (!slider.closest('.gm-style-iw')) return; // Only if info window is open
        if (e.key === 'ArrowLeft' && currentIndex > 0) {
          updateSlide(currentIndex - 1);
        } else if (e.key === 'ArrowRight' && currentIndex < listings.length - 1) {
          updateSlide(currentIndex + 1);
        }
      });

      // Initialize first slide
      updateSlide(0);
    }, 100);

    return sliderHtml;
  }

  function performMarkerUpdate(markerListings) {
    if (!map || !markerListings) {
        return Promise.resolve();
    }

    return new Promise((resolve, reject) => {
        try {
            const bounds = map.getBounds();
            const zoom = map.getZoom();
            const currentMarkers = markerClusterer ? markerClusterer.getMarkers() : [];

            const visibleMarkers = [];
            const newMarkersCache = new Map();

            // Process new listings and create/update markers
            markerListings.forEach(function(markerListing) {
                if (!markerListing || !markerListing.latitude || !markerListing.longitude) return;

                const lat = Number(markerListing.latitude);
                const lng = Number(markerListing.longitude);
                if (isNaN(lat) || isNaN(lng)) return;

                const position = new google.maps.LatLng(lat, lng);
                const markerId = `${lat}-${lng}`;

                let marker = markersCache.get(markerId);

                if (!marker) {
                    // Get marker styling options from the map element dataset
                    const markerColor = mapEl.dataset.markerColor || '#000000';
                    const markerStrokeColor = mapEl.dataset.markerStrokeColor || '#FFFFFF';
                    const markerIconType = mapEl.dataset.markerIconType || 'circle';
                    const markerSize = parseInt(mapEl.dataset.markerSize) || 8;

                    // Define marker icon based on type
                    let icon;
                    switch(markerIconType) {
                        case 'standard':
                            icon = {
                                url: `data:image/svg+xml,${encodeURIComponent(`
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24">
                                        <path fill="${markerColor}" d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/>
                                    </svg>
                                `)}`,
                                scaledSize: new google.maps.Size(markerSize * 3, markerSize * 3),
                                anchor: new google.maps.Point(markerSize * 1.5, markerSize * 3)
                            };
                            break;
                        case 'circle':
                            icon = {
                                path: google.maps.SymbolPath.CIRCLE,
                                scale: markerSize,
                                fillColor: markerColor,
                                fillOpacity: 1,
                                strokeWeight: 1,
                                strokeColor: markerStrokeColor,
                            };
                            break;
                        case 'square':
                            icon = {
                                path: 'M -1 -1 L 1 -1 L 1 1 L -1 1 Z',
                                scale: markerSize,
                                fillColor: markerColor,
                                fillOpacity: 1,
                                strokeWeight: 1,
                                strokeColor: markerStrokeColor,
                            };
                            break;
                        case 'triangle':
                            icon = {
                                path: 'M 0 -1 L 1 1 L -1 1 Z',
                                scale: markerSize,
                                fillColor: markerColor,
                                fillOpacity: 1,
                                strokeWeight: 1,
                                strokeColor: markerStrokeColor,
                            };
                            break;
                        case 'star':
                            icon = {
                                path: 'M 0 -1 L 0.3 -0.3 L 1 -0.3 L 0.5 0.1 L 0.8 1 L 0 0.5 L -0.8 1 L -0.5 0.1 L -1 -0.3 L -0.3 -0.3 Z',
                                scale: markerSize,
                                fillColor: markerColor,
                                fillOpacity: 1,
                                strokeWeight: 1,
                                strokeColor: markerStrokeColor,
                            };
                            break;
                        case 'pin':
                            icon = {
                                path: 'M 0 0 L 0 -1 C 0.5 -1 1 -0.5 1 0 C 1 0.5 0.5 1 0 1 C -0.5 1 -1 0.5 -1 0 C -1 -0.5 -0.5 -1 0 -1 Z',
                                scale: markerSize,
                                fillColor: markerColor,
                                fillOpacity: 1,
                                strokeWeight: 1,
                                strokeColor: markerStrokeColor,
                            };
                            break;
                        default:
                            icon = {
                                path: google.maps.SymbolPath.CIRCLE,
                                scale: markerSize,
                                fillColor: markerColor,
                                fillOpacity: 1,
                                strokeWeight: 1,
                                strokeColor: markerStrokeColor,
                            };
                    }

                    marker = new google.maps.Marker({
                        position: position,
                        map: null,
                        optimized: true,
                        clickable: true,
                        icon: icon
                    });

                    marker.addListener('click', () => {
                        showInfoWindow(marker, markerListing.listings);
                    });
                }

                newMarkersCache.set(markerId, marker);
                visibleMarkers.push(marker);
            });

            // Only clear and update markers if we have new ones to show
            if (visibleMarkers.length > 0) {
                if (markerClusterer) {
                    markerClusterer.clearMarkers();
                    markerClusterer.addMarkers(visibleMarkers);
                }
                markersCache = newMarkersCache;
            }

            hasInitializedMarkers = true;
            resolve();
        } catch (error) {
            console.error('[Map] Error updating markers:', error);
            reject(error);
        }
    });
  }

  function updateMarkers(markerListings) {
    if (!Array.isArray(markerListings)) {
      return Promise.resolve();
    }

    // If there's a pending update, cancel it
    if (pendingMarkerUpdate) {
      clearTimeout(pendingMarkerUpdate);
    }

    // Return a Promise that resolves after the marker update
    return new Promise((resolve) => {
      pendingMarkerUpdate = setTimeout(() => {
        performMarkerUpdate(markerListings)
          .then(resolve)
          .catch(() => {
            resolve(); // Resolve even on error to maintain chain
          });
      }, 100);
    });
  }

  // Handle resize events
  window.addEventListener('resize', () => {
    if (mapContainer && map) {
      google.maps.event.trigger(map, 'resize');
    }
  }, { passive: true });

  // Map scroll functionality
  function initMapScrollBehavior() {
    const mapContainer = document.getElementById('map-container');
    const listingResults = document.getElementById('listing-results');
    const listingsContainer = document.querySelector('.listings-container');

    if (!mapContainer || !listingResults || !listingsContainer) {
      return;
    }

    // Only initialize if map is shown and not full width
    const isFullWidth = listingResults.classList.contains('full-width-map');
    const isMapShown = !listingResults.classList.contains('map-hidden');

    if (isFullWidth || !isMapShown) {
      return;
    }

    function updateMapPosition() {
      // Early return if required elements don't exist
      if (!mapContainer || !map) {
        return;
      }

      const scrollY = window.pageYOffset || document.documentElement.scrollTop;
      const listingsRect = listingsContainer.getBoundingClientRect();
      const mapRect = mapContainer.getBoundingClientRect();

      // Calculate actual distance from browser window top (including scroll)
      const distanceFromWindowTop = mapRect.top - scrollY;

      try {
        // Reset map container styles for measurement
        mapContainer.style.position = '';
        mapContainer.style.top = '';
        mapContainer.style.bottom = '';

        // Adjust height based on actual distance from browser window top
        const adjustedHeight = `calc(100vh - ${distanceFromWindowTop}px)`;

        const listingsTop = window.pageYOffset + listingsRect.top;
        const listingsBottom = window.pageYOffset + listingsRect.bottom;
        const mapHeight = mapRect.height;
        const windowHeight = window.innerHeight;

        if (scrollY >= listingsTop) {
          // Calculate if we're near the bottom of the listings
          const distanceToBottom = listingsBottom - (scrollY + windowHeight);

          if (distanceToBottom <= 0) {
            // At the bottom of listings - keep map visible but fixed to bottom
            mapContainer.style.position = 'absolute';
            mapContainer.style.top = 'auto';
            mapContainer.style.bottom = '0';
            mapContainer.style.height = '100vh';
          } else {
            // Fix to top of viewport
            mapContainer.style.position = 'fixed';
            mapContainer.style.top = '0';
            mapContainer.style.height = '100vh';
          }
        } else {
          // Reset to original position
          mapContainer.style.position = 'absolute';
          mapContainer.style.top = '0';
          mapContainer.style.height = adjustedHeight;
        }

        // Ensure map fills container
        if (map && map.style) {
          map.style.height = '100%';
          // Trigger resize event on the map to ensure it renders correctly
          requestAnimationFrame(() => {
            if (map && typeof google !== 'undefined') {
              google.maps.event.trigger(map, 'resize');
            }
          });
        }
      } catch (error) {
        // Silent catch - no need to log position errors
      }
    }

    // Throttle scroll event
    let ticking = false;
    document.addEventListener('scroll', () => {
      if (!ticking) {
        window.requestAnimationFrame(() => {
          updateMapPosition();
          ticking = false;
        });
        ticking = true;
      }
    });

    // Update on window resize
    let resizeTimeout;
    window.addEventListener('resize', () => {
      clearTimeout(resizeTimeout);
      resizeTimeout = setTimeout(() => {
        updateMapPosition();
      }, 100);
    });

    // Listen for listing updates
    const resultsContainer = document.getElementById('results');
    if (resultsContainer) {
      const observer = new MutationObserver(() => {
        updateMapPosition();
      });

      observer.observe(resultsContainer, {
        childList: true,
        subtree: true
      });
    }

    // Initial position update
    updateMapPosition();
  }

  // Initialize map scroll behavior when DOM is ready
  document.addEventListener('DOMContentLoaded', () => {
    initMapScrollBehavior();
  });

  function initializeMapEvents() {
    if (!map) return;

    map.addListener('click', () => {
      if (currentInfoWindow) {
        currentInfoWindow.close();
      }
    });

    map.addListener('dragstart', () => {
      if (currentInfoWindow) {
        currentInfoWindow.close();
      }
      isDragging = true;
      userInitiatedChange = true;
      document.body.classList.add('loading');
    });

    window.addEventListener('scroll', () => {
      isScrolling = true;
      clearTimeout(scrollTimeout);
      scrollTimeout = setTimeout(() => {
        isScrolling = false;
      }, 150);
    }, { passive: true });

    map.addListener('dragend', () => {
      isDragging = false;
      hasViewportChanged = true;
      const now = Date.now();
      if (now - lastUpdateTime > VIEWPORT_UPDATE_DELAY) {
        lastUpdateTime = now;
        scheduleViewportUpdate();
      }
    });

    map.addListener('zoom_changed', () => {
      isZooming = true;
      hasViewportChanged = true;
      userInitiatedChange = true;
      document.body.classList.add('loading');
      const now = Date.now();
      if (now - lastUpdateTime > VIEWPORT_UPDATE_DELAY) {
        scheduleViewportUpdate();
      }
    });

    map.addListener('bounds_changed', () => {
      if (isZooming || isDragging) {
        document.body.classList.add('loading');
      }
    });

    map.addListener('idle', () => {
      if (userInitiatedChange || (hasViewportChanged && !isScrolling)) {
        const now = Date.now();
        if (now - lastUpdateTime > VIEWPORT_UPDATE_DELAY) {
          lastUpdateTime = now;
          hasViewportChanged = false;
          isZooming = false;
          userInitiatedChange = false;
          scheduleViewportUpdate();
        }
      } else {
        document.body.classList.remove('loading');
      }
    });
  }

  function scheduleViewportUpdate() {
    if (isInitialMapLoad) {
        return;
    }

    if (viewportUpdateTimeout) {
        clearTimeout(viewportUpdateTimeout);
    }

    if (!isViewportUpdatePending) {
        viewportUpdateTimeout = setTimeout(() => {
            isViewportUpdatePending = true;
            const bounds = map.getBounds();

            if (!bounds) {
                isViewportUpdatePending = false;
                document.body.classList.remove('loading');
                return;
            }

            // Get content type from the listing results element
            const listingResults = document.getElementById('listing-results');
            const contentType = listingResults ? listingResults.dataset.contentType : 'listings';

            // Set listing type based on content type
            const urlParams = new URLSearchParams(window.location.search);
            if (contentType === 'rent') {
                urlParams.set('listing_type', 'rent');
            }

            if (userInitiatedChange || !lastBounds || !areBoundsSimilar(lastBounds, bounds)) {
                if (window.listingSearch?.updateListingsWithViewport) {
                    window.listingSearch.updateListingsWithViewport(bounds)
                        .finally(() => {
                            isViewportUpdatePending = false;
                            lastBounds = bounds;
                            document.body.classList.remove('loading');
                        });
                } else {
                    isViewportUpdatePending = false;
                    document.body.classList.remove('loading');
                }
            } else {
                isViewportUpdatePending = false;
                document.body.classList.remove('loading');
            }
        }, VIEWPORT_UPDATE_DELAY);
    }
  }

  async function initMap() {
    if (!mapEl || typeof google === 'undefined' || hasInitializedMap) return Promise.resolve();

    try {
        document.body.classList.add('loading-map');
        isInitialMapLoad = true;
        hasInitializedMap = true;

        // Get URL parameters
        const urlParams = new URLSearchParams(window.location.search);
        const viewport = {
            ne_lat: urlParams.get('viewport_ne_lat'),
            ne_lng: urlParams.get('viewport_ne_lng'),
            sw_lat: urlParams.get('viewport_sw_lat'),
            sw_lng: urlParams.get('viewport_sw_lng')
        };

        // Get content type from the listing results element
        const listingResults = document.getElementById('listing-results');
        const contentType = listingResults ? listingResults.dataset.contentType : 'listings';

        // Set listing type based on content type
        if (contentType === 'rent') {
            urlParams.set('listing_type', 'rent');
        }

        // Set initial map position
        const centerLat = urlParams.get('latitude') || Number(mapEl.dataset.mapLatitude) || 46.8182;
        const centerLng = urlParams.get('longitude') || Number(mapEl.dataset.mapLongitude) || 8.2275;
        const zoomLevel = Number(mapEl.dataset.mapZoom) || 11;
        const mapStyle = mapEl.dataset.mapStyle || 'default';

        // Map styles
        const mapStyles = {
            'default': [{
                featureType: 'poi',
                elementType: 'labels',
                stylers: [{ visibility: 'off' }]
            }],
            'greyscale': [
                {
                    "featureType": "landscape",
                    "elementType": "all",
                    "stylers": [
                        {
                            "color": "#f2f2f2"
                        }
                    ]
                },
                {
                    "featureType": "landscape",
                    "elementType": "labels.icon",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "landscape",
                    "elementType": "labels",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "landscape",
                    "elementType": "geometry.fill",
                    "stylers": [
                        {
                            "color": "#ffffff"
                        }
                    ]
                },
                {
                    "featureType": "landscape.man_made",
                    "elementType": "geometry.fill",
                    "stylers": [
                        {
                            "color": "#ffffff"
                        }
                    ]
                },
                {
                    "featureType": "poi",
                    "elementType": "all",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "poi",
                    "elementType": "labels.icon",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "poi",
                    "elementType": "labels",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "road",
                    "elementType": "all",
                    "stylers": [
                        {
                            "saturation": -100
                        },
                        {
                            "lightness": 45
                        }
                    ]
                },
                {
                    "featureType": "road",
                    "elementType": "geometry.fill",
                    "stylers": [
                        {
                            "color": "#eeeeee"
                        }
                    ]
                },
                {
                    "featureType": "road",
                    "elementType": "labels.text.fill",
                    "stylers": [
                        {
                            "color": "#7b7b7b"
                        }
                    ]
                },
                {
                    "featureType": "road",
                    "elementType": "labels.text.stroke",
                    "stylers": [
                        {
                            "color": "#ffffff"
                        }
                    ]
                },
                {
                    "featureType": "road.highway",
                    "elementType": "all",
                    "stylers": [
                        {
                            "visibility": "simplified"
                        }
                    ]
                },
                {
                    "featureType": "road.arterial",
                    "elementType": "labels.icon",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "transit",
                    "elementType": "all",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "transit",
                    "elementType": "labels.icon",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "transit",
                    "elementType": "labels",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "administrative",
                    "elementType": "labels.icon",
                    "stylers": [
                        {
                            "visibility": "off"
                        }
                    ]
                },
                {
                    "featureType": "administrative",
                    "elementType": "labels.text.fill",
                    "stylers": [
                        {
                            "color": "#5a5a5a"
                        }
                    ]
                },
                {
                    "featureType": "administrative",
                    "elementType": "labels.text.stroke",
                    "stylers": [
                        {
                            "color": "#ffffff"
                        }
                    ]
                },
                {
                    "featureType": "water",
                    "elementType": "all",
                    "stylers": [
                        {
                            "color": "#46bcec"
                        },
                        {
                            "visibility": "on"
                        }
                    ]
                },
                {
                    "featureType": "water",
                    "elementType": "geometry.fill",
                    "stylers": [
                        {
                            "color": "#c8d7d4"
                        }
                    ]
                },
                {
                    "featureType": "water",
                    "elementType": "labels.text.fill",
                    "stylers": [
                        {
                            "color": "#070707"
                        }
                    ]
                },
                {
                    "featureType": "water",
                    "elementType": "labels.text.stroke",
                    "stylers": [
                        {
                            "color": "#ffffff"
                        }
                    ]
                }
            ]
        };

        // Prepare map options
        const mapOptions = {
            zoom: zoomLevel,
            center: new google.maps.LatLng(centerLat, centerLng),
            gestureHandling: 'greedy',
            styles: mapStyles[mapStyle] || mapStyles['default'],
            maxZoom: 15,
            minZoom: 7,
            optimized: true
        };

        // Initialize map
        map = new google.maps.Map(mapEl, mapOptions);

        // Only set viewport if parameters exist in URL
        if (viewport.ne_lat && viewport.ne_lng && viewport.sw_lat && viewport.sw_lng) {
            const bounds = new google.maps.LatLngBounds(
                new google.maps.LatLng(viewport.sw_lat, viewport.sw_lng),
                new google.maps.LatLng(viewport.ne_lat, viewport.ne_lng)
            );
            map.fitBounds(bounds);
            hasSetInitialViewport = true;
        }

        const clusterStyles = [{
            width: 30,
            height: 30,
            className: 'custom-clustericon-1',
        },
        {
            width: 40,
            height: 40,
            className: 'custom-clustericon-2',
        },
        {
            width: 50,
            height: 50,
            className: 'custom-clustericon-3',
        }];

        const clusterOptions = {
            styles: clusterStyles,
            clusterClass: 'custom-clustericon',
            maxZoom: 14,
            minimumClusterSize: 3,
            gridSize: 50
        };

        markerClusterer = new MarkerClusterer(map, null, clusterOptions);

        initializeMapEvents();

        // IMPORTANT: Skip initial viewport update if we have initial listings data
        const hasInitialListings = window.listingSearch &&
                                 window.listingSearch.initialListingsData &&
                                 window.listingSearch.initialListingsData.length > 0;

        // Only update viewport if we don't have initial data and no viewport params
        const hasViewportParams = urlParams.has('viewport_ne_lat') &&
                                urlParams.has('viewport_ne_lng') &&
                                urlParams.has('viewport_sw_lat') &&
                                urlParams.has('viewport_sw_lng');

        if (!hasViewportParams && !hasInitialListings && !hasSetInitialViewport) {
            // Don't update listings on initial load, just set the viewport
            const bounds = map.getBounds();
            if (bounds) {
                hasSetInitialViewport = true;
            }
            isInitialMapLoad = false;
        } else {
            // If we have initial data, just update markers without triggering a listings update
            if (hasInitialListings && !hasInitializedMarkers) {
                hasInitializedMarkers = true;
                await updateMarkers(window.listingSearch.initialListingsData);
            }
            isInitialMapLoad = false;
        }

        return Promise.resolve(map);
    } catch (error) {
        console.error('Error initializing map:', error);
        isInitialMapLoad = false;
        hasInitializedMap = false;
        return Promise.reject(error);
    } finally {
        document.body.classList.remove('loading-map');
    }
  }

  // Expose necessary functions
  window.raMapFunctions = {
    initMap: initMap,
    updateMarkers: updateMarkers,
    getMap: () => map
  };

})(jQuery);
