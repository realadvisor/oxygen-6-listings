(function($) {
  'use strict';

  class CustomPlacesAutocomplete {
    constructor() {
      // Initialize the input element
      this.input = document.querySelector('#locality-search');
      if (!this.input) return;
      if (this.input.dataset.autoplacesInitialized === 'true') return;
      this.input.dataset.autoplacesInitialized = 'true';

      // Create results container
      this.resultsContainer = document.createElement('div');
      this.resultsContainer.className = 'search-results-container';

      // Create close button
      this.closeButton = document.createElement('button');
      this.closeButton.className = 'locality-search-close';
      this.closeButton.innerHTML = '×';

      // Insert close button after input
      this.input.parentNode.style.position = 'relative';
      this.input.parentNode.appendChild(this.closeButton);
      this.input.parentNode.appendChild(this.resultsContainer);

      // Initialize Google Places service
      this.placesService = new google.maps.places.AutocompleteService();

      // Track current selection
      this.selectedIndex = -1;
      this.results = [];

      // Bind events
      this.input.addEventListener('input', this.handleInput.bind(this));
      this.input.addEventListener('focus', () => {
        if (this.input.value.trim().length > 0) {
          this.showResults();
          this.closeButton.style.display = 'flex';
        }
      });
      this.input.addEventListener('keydown', this.handleKeydown.bind(this));

      // Add close button event
      this.closeButton.addEventListener('click', (e) => {
        e.preventDefault();
        this.resetSearch();
      });

      document.addEventListener('click', (e) => {
        if (!this.input.contains(e.target) && !this.resultsContainer.contains(e.target) && !this.closeButton.contains(e.target)) {
          this.hideResults();
        }
      });
    }

    handleKeydown(event) {
      const resultItems = this.resultsContainer.querySelectorAll('.result-item');
      const isVisible = this.resultsContainer.style.display === 'block';

      if (!isVisible || resultItems.length === 0) return;

      switch (event.key) {
        case 'ArrowDown':
          event.preventDefault();
          this.selectedIndex = Math.min(this.selectedIndex + 1, resultItems.length - 1);
          this.updateSelection(resultItems);
          break;

        case 'ArrowUp':
          event.preventDefault();
          this.selectedIndex = Math.max(this.selectedIndex - 1, -1);
          this.updateSelection(resultItems);
          break;

        case 'Enter':
          event.preventDefault();
          if (this.selectedIndex >= 0 && this.selectedIndex < this.results.length) {
            this.handleResultClick(this.results[this.selectedIndex]);
          }
          break;

        case 'Escape':
          event.preventDefault();
          this.hideResults();
          break;
      }
    }

    updateSelection(resultItems) {
      // Remove highlight from all items
      resultItems.forEach(item => {
        item.style.backgroundColor = 'transparent';
        item.setAttribute('aria-selected', 'false');
      });

      // Highlight selected item
      if (this.selectedIndex >= 0) {
        const selectedItem = resultItems[this.selectedIndex];
        selectedItem.style.backgroundColor = '#f5f5f5';
        selectedItem.setAttribute('aria-selected', 'true');

        // Ensure the selected item is visible in the scrollable container
        const container = this.resultsContainer;
        const itemTop = selectedItem.offsetTop;
        const itemBottom = itemTop + selectedItem.offsetHeight;
        const containerTop = container.scrollTop;
        const containerBottom = containerTop + container.offsetHeight;

        if (itemTop < containerTop) {
          container.scrollTop = itemTop;
        } else if (itemBottom > containerBottom) {
          container.scrollTop = itemBottom - container.offsetHeight;
        }
      }
    }

    handleInput(event) {
      const query = event.target.value.trim();
      this.closeButton.style.display = query.length > 0 ? 'flex' : 'none';
      this.selectedIndex = -1;

      if (query.length === 0) {
        this.clearResults();
        return;
      }

      this.getPlacePredictions(query);
    }

    getPlacePredictions(query) {
      const request = {
        input: query,
        componentRestrictions: { country: 'CH' },
        types: ['(regions)']
      };

      this.placesService.getPlacePredictions(request, (predictions, status) => {
        if (status === google.maps.places.PlacesServiceStatus.OK && predictions) {
          this.results = predictions;
          this.displayResults(predictions);
        } else {
          this.clearResults();
        }
      });
    }

    displayResults(predictions) {
      this.clearResults();

      predictions.forEach((prediction, index) => {
        const resultItem = document.createElement('div');
        resultItem.className = 'result-item';
        resultItem.setAttribute('role', 'option');
        resultItem.setAttribute('aria-selected', 'false');
        resultItem.innerHTML = `
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512">
            <path d="M172.3 501.7C27 291 0 269.4 0 192 0 86 86 0 192 0s192 86 192 192c0 77.4-27 99-172.3 309.7-9.5 13.8-29.9 13.8-39.5 0zM192 272c44.2 0 80-35.8 80-80s-35.8-80-80-80-80 35.8-80 80 35.8 80 80 80z"/>
          </svg>
          ${prediction.description}
        `;

        resultItem.addEventListener('mouseenter', () => {
          this.selectedIndex = index;
          this.updateSelection(this.resultsContainer.querySelectorAll('.result-item'));
        });

        resultItem.addEventListener('click', () => this.handleResultClick(prediction));
        this.resultsContainer.appendChild(resultItem);
      });

      this.showResults();
    }

    handleResultClick(prediction) {
      this.input.value = prediction.description;

      // Use Geocoder for efficient place ID resolution
      const geocoder = new google.maps.Geocoder();
      geocoder.geocode({
        placeId: prediction.place_id
      }, (results, status) => {
        if (status === 'OK' && results[0] && results[0].geometry) {
          const geometry = results[0].geometry;
          const location = geometry.location;
          const viewport = geometry.viewport;

          const isListView = document.querySelector('.listings-container')?.classList.contains('map-hidden');
          const isSearchComponent = document.querySelector('.search-container') !== null;

          let bounds;
          if (isListView) {
            // For list view, create a wider viewport (approximately 15km radius)
            const center = location;
            const latKmRatio = 0.009;
            const lngKmRatio = 0.014;
            const radius = 15;

            bounds = {
              getNorthEast: () => ({
                lat: () => center.lat() + (latKmRatio * radius),
                lng: () => center.lng() + (lngKmRatio * radius)
              }),
              getSouthWest: () => ({
                lat: () => center.lat() - (latKmRatio * radius),
                lng: () => center.lng() - (lngKmRatio * radius)
              })
            };
          } else {
            const effectiveViewport = viewport || new google.maps.LatLngBounds(
              new google.maps.LatLng(
                location.lat() - 0.1,
                location.lng() - 0.1
              ),
              new google.maps.LatLng(
                location.lat() + 0.1,
                location.lng() + 0.1
              )
            );

            bounds = {
              getNorthEast: () => ({
                lat: () => effectiveViewport.getNorthEast().lat(),
                lng: () => effectiveViewport.getNorthEast().lng()
              }),
              getSouthWest: () => ({
                lat: () => effectiveViewport.getSouthWest().lat(),
                lng: () => effectiveViewport.getSouthWest().lng()
              })
            };
          }

          // Update map if it exists and is visible (not in list view)
          if (!isListView && window.raMapFunctions?.getMap) {
            const map = window.raMapFunctions.getMap();
            if (map) {
              const isGeneva = prediction.description.toLowerCase().includes('geneva') ||
                             prediction.description.toLowerCase().includes('genève');

              map.fitBounds(viewport || bounds);

              if (isGeneva) {
                google.maps.event.addListenerOnce(map, 'idle', () => {
                  map.setZoom(12);
                });
              }
            }
          }

          // Only update listings and URL if we're not in the search component
          if (!isSearchComponent && window.listingSearch?.updateListingsWithViewport) {
            const urlParams = new URLSearchParams(window.location.search);
            urlParams.set('order_by', 'nearest');

            // Update the order_by select field if it exists
            const orderBySelect = document.getElementById('order_by');
            if (orderBySelect) {
              // Get the Choices instance from the global scope
              if (window.choicesInstances && window.choicesInstances.order_by) {
                window.choicesInstances.order_by.setChoiceByValue('nearest');
              } else {
                // Fallback for regular select
                orderBySelect.value = 'nearest';
                // Trigger change event
                orderBySelect.dispatchEvent(new Event('change'));
              }
            }

            const boundsWithSort = {
              ...bounds,
              getNorthEast: bounds.getNorthEast,
              getSouthWest: bounds.getSouthWest,
              getCenter: () => ({
                lat: () => (bounds.getNorthEast().lat() + bounds.getSouthWest().lat()) / 2,
                lng: () => (bounds.getNorthEast().lng() + bounds.getSouthWest().lng()) / 2
              })
            };

            document.body.classList.add('loading');
            history.replaceState(null, '', `?${urlParams.toString()}`);

            const mapUpdatePromise = new Promise((resolve) => {
              if (!isListView && window.raMapFunctions?.getMap) {
                const map = window.raMapFunctions.getMap();
                if (map) {
                  const isGeneva = prediction.description.toLowerCase().includes('geneva') ||
                                prediction.description.toLowerCase().includes('genève');

                  map.fitBounds(viewport || bounds);

                  if (isGeneva) {
                    google.maps.event.addListenerOnce(map, 'idle', () => {
                      map.setZoom(12);
                      resolve();
                    });
                  } else {
                    google.maps.event.addListenerOnce(map, 'idle', resolve);
                  }
                } else {
                  resolve();
                }
              } else {
                resolve();
              }
            });

            mapUpdatePromise.then(() => {
              return window.listingSearch.updateListingsWithViewport(boundsWithSort, prediction.description);
            })
            .finally(() => {
              if (!window.listingSearch?.isUpdating) {
                document.body.classList.remove('loading');
              }
            });
          }

          const event = new CustomEvent('placeSelected', {
            detail: {
              viewport: viewport || bounds,
              location: location
            },
            bubbles: true
          });
          this.input.dispatchEvent(event);

          // If we're in the search component, trigger the search button click only if property type is not enabled
          if (isSearchComponent) {
            const searchButton = document.getElementById('search-button');
            const propertyTypeSelect = document.getElementById('property_type');
            const propertyTypeEnabled = propertyTypeSelect && propertyTypeSelect.closest('.search-container') !== null;
            
            if (searchButton && !propertyTypeEnabled) {
              searchButton.click();
            }
          }
        }
      });

      this.hideResults();
    }

    showResults() {
      if (this.resultsContainer.children.length > 0) {
        this.resultsContainer.style.display = 'block';
      }
    }

    hideResults() {
      this.resultsContainer.style.display = 'none';
    }

    clearResults() {
      while (this.resultsContainer.firstChild) {
        this.resultsContainer.removeChild(this.resultsContainer.firstChild);
      }
      this.hideResults();
    }

    resetSearch() {
      this.input.value = '';
      this.closeButton.style.display = 'none';
      this.clearResults();

      const map = window.raMapFunctions?.getMap();
      if (!map) return;

      const mapEl = document.getElementById('map');
      if (!mapEl) return;

      const initialLat = parseFloat(mapEl.dataset.mapLatitude) || 46.8182;
      const initialLng = parseFloat(mapEl.dataset.mapLongitude) || 8.2275;
      const initialZoom = parseInt(mapEl.dataset.mapZoom) || 11;

      map.setCenter({ lat: initialLat, lng: initialLng });
      map.setZoom(initialZoom);

      if (window.listingSearch?.updateListingsWithViewport) {
        const bounds = map.getBounds();
        window.listingSearch.updateListingsWithViewport(bounds);
      }

      const event = new CustomEvent('placeReset', {
        bubbles: true
      });
      this.input.dispatchEvent(event);
    }
  }

  // Add this function after the class definition but before initialization
  function calculateBoundingBox(latitude, longitude, radiusKm) {
    // Earth's radius in kilometers
    const R = 6371;

    // Convert radius from kilometers to radians
    const radiusInRadian = radiusKm / R;

    // Convert latitude and longitude to radians
    const lat = latitude * Math.PI / 180;
    const lon = longitude * Math.PI / 180;

    // Calculate bounding box
    const latMin = lat - radiusInRadian;
    const latMax = lat + radiusInRadian;

    // Adjust longitude based on latitude to maintain approximate distance
    const lonMin = lon - radiusInRadian / Math.cos(lat);
    const lonMax = lon + radiusInRadian / Math.cos(lat);

    // Convert back to degrees
    return {
      north: latMax * 180 / Math.PI,
      south: latMin * 180 / Math.PI,
      east: lonMax * 180 / Math.PI,
      west: lonMin * 180 / Math.PI
    };
  }

  // Initialize when DOM is ready
  function initializeCustomPlacesAutocomplete() {
    if (!document.querySelector('#locality-search')) return;
    new CustomPlacesAutocomplete();

    // Check if we're on the results page and have a search query
    const urlParams = new URLSearchParams(window.location.search);
    const searchQuery = urlParams.get('search_query');

    if (searchQuery) {
      const input = document.querySelector('#locality-search');
      if (input) {
        // Set the value without triggering the search
        input.value = searchQuery;

        // If we have viewport parameters, set them on the search button
        const searchButton = document.getElementById('search-button');
        if (searchButton) {
          const neLat = urlParams.get('viewport_ne_lat');
          const neLng = urlParams.get('viewport_ne_lng');
          const swLat = urlParams.get('viewport_sw_lat');
          const swLng = urlParams.get('viewport_sw_lng');

          if (neLat && neLng && swLat && swLng) {
            searchButton.dataset.neLat = neLat;
            searchButton.dataset.neLng = neLng;
            searchButton.dataset.swLat = swLat;
            searchButton.dataset.swLng = swLng;
          }
        }
      }
    }
  }

  document.addEventListener('DOMContentLoaded', initializeCustomPlacesAutocomplete);
  document.addEventListener('contentChanged', initializeCustomPlacesAutocomplete);

  // Make it available globally
  window.CustomPlacesAutocomplete = CustomPlacesAutocomplete;
  window.initializeCustomPlacesAutocomplete = initializeCustomPlacesAutocomplete;

})(jQuery);
