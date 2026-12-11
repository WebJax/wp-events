document.addEventListener('DOMContentLoaded', function() {
    const carousels = document.querySelectorAll('.wp-events-carousel.swiper');

    if (typeof Swiper !== 'undefined') {
        carousels.forEach(function(carousel) {
            new Swiper(carousel, {
                slidesPerView: 1,
                spaceBetween: 20,
                loop: true,
                pagination: {
                    el: carousel.querySelector('.swiper-pagination'),
                    clickable: true,
                },
                navigation: {
                    nextEl: carousel.querySelector('.swiper-button-next'),
                    prevEl: carousel.querySelector('.swiper-button-prev'),
                },
                breakpoints: {
                    640: {
                        slidesPerView: 2,
                    },
                    1024: {
                        slidesPerView: 3,
                    },
                },
                autoplay: {
                    delay: 5000,
                    disableOnInteraction: false,
                },
            });
        });
    }

    const filterForm = document.querySelector('.event-filters-form');
    if (filterForm) {
        filterForm.querySelectorAll('select').forEach(function(select) {
            select.addEventListener('change', function() {
                filterForm.submit();
            });
        });
    }
});
