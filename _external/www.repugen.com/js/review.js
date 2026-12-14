function include(file) {
    var script = document.createElement('script');
    script.src = file;
    script.async = false;
    script.type = 'text/javascript';
    //script.defer = true;
    document.getElementsByTagName('head').item(0).appendChild(script);
}

function include_css(file) {
    var link = document.createElement('link');
    link.href = file;
    link.rel = "stylesheet";
    link.type = 'text/css';
    //script.defer = true;
    document.getElementsByTagName('head').item(0).appendChild(link);
}
include_css("https://fonts.googleapis.com/css?family=Poppins:300,400,400i,500,500i,600,600i,700");

if (typeof jQuery == 'undefined') {
    include('https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js');
}
///* Include Many js files */
include('https://www.repugen.com/widget/tiny-slider.js');

var SecretKey = document.getElementById("SecretKey").getAttribute("data-SecretKey");
var count = document.getElementById("SecretKey").getAttribute("data-count");
var Isautoplay = document.getElementById("SecretKey").getAttribute("data-autoplay");
var sliderType = document.getElementById("SecretKey").getAttribute("data-type");
var autoplay = Isautoplay == null || Isautoplay == undefined ? false : Isautoplay.toLowerCase() === "true";
var session_code = "repugen_widget_code_" + SecretKey.replace(",", "-");

if (sliderType === 'rotator') {
    include_css("https://www.repugen.com/widget/tiny-slider.css");
    include_css("https://www.repugen.com/widget/tiny-slider-rotator.css");
}
else if (sliderType == 'carousel') {
    include_css("https://www.repugen.com/widget/tiny-slider.css");
    include_css("https://www.repugen.com/widget/tiny-slider-carousel.css");
}
else {
    include_css("https://www.repugen.com/widget/tiny-slider.css");
}
include_css("https://www.repugen.com/widget/tiny-slider-bullet.css");
window.onload = function () {

    if (typeof jQuery == 'undefined') {
        //do nothing
    }
    else if (jQuery) {
        var hc = '<div class="rep-container"><div class="rep-testimonial-slider-main" id="Review"><div style="text-align: center;"><img alt="loading..." src="https://www.repugen.com/widget/30.gif"></div></div><input type="hidden" id="page" name="page" value="1"><div style="text-align:center;padding: 0 0 20px 0px;" id="powby"></div></div>';
        jQuery("#rev-widget").append(hc);

        if (typeof (Storage) !== "undefined") {
            // Code for localStorage.
            var key = session_code;
            if (key in sessionStorage) {
                var sessionWidget = sessionStorage.getItem(session_code);

                if (sessionWidget !== '' && sessionWidget !== undefined && sessionWidget !== null) {
                    jQuery('#Review').html(sessionWidget);
                    slider();
                    getPowBy('1');
                }
                else {
                    jQuery('#Review').html('');
                    jQuery('#powby').html('');
                }
                
            }
            else {
                getList('1');
            }
        } else {
            // Sorry! No Web Storage support..
            getList('1');
        }





    } else {
        //do nothing
    }
}

function getList(onload) {
    jQuery.ajax({
        type: 'POST',
        url: 'https://www.repugen.com/api/RepuGenApp/getreview',
        data: { page: '0', SecretKey: SecretKey, count: count },
        success: function (data) {
            var r = data["reviews"]["review"];
            var widget = r[0]["widget"];
            var pwby = data["PowBy"];
            sessionStorage.setItem(session_code, widget);

            if (widget !== '' && widget !== undefined && widget !== null) {
                if (onload === '1') {
                    jQuery('#Review').html(widget);
                    slider();
                    jQuery('#powby').html(pwby);
                }
                else {
                    setTimeout(function () { jQuery('#Review').append(widget); slider(); jQuery('#powby').append(pwby); }, 5000);
                }
            }
            else {
                jQuery('#Review').html('');
                jQuery('#powby').html('');
            }

            

        }
    });
}

function getPowBy(onload) {
    jQuery.ajax({
        type: 'POST',
        url: 'https://www.repugen.com/api/RepuGenApp/getpowbyforwidget',
        data: { page: '0', SecretKey: SecretKey, count: count },
        success: function (data) {
            var pwby = data;
            console.log(data);
            console.log(pwby);
            if (onload === '1') {
                jQuery('#powby').html(pwby);
            }
            else {
                setTimeout(function () { jQuery('#powby').append(pwby); }, 5000);
            }

        }
    });
}


function slider() {
    if (sliderType == 'rotator') {
        autoplay = true;
        sliderRotator();
    }
    else if (sliderType == 'slider') {
        autoplay = true;
        sliderCarousel();
    }
    else if (sliderType == 'carousel') {
        autoplay = true;
        sliderCarousel();
    }
    else if (sliderType == 'list') {

    }
    else {
        autoplay = true;
        sliderCarousel();
    }
}

function sliderCarousel() {
    var slider = tns({
        container: '.rep-testimonial-slider-main',
        items: 1,
        gutter: 0,
        mouseDrag: true,
        nav: true,
        navPosition: 'bottom',
        autoplay: autoplay,
        autoplayButtonOutput: true,
        responsive: {
            640: {
                items: 2
            },

            900: {
                items: 3
            }
        },
        slideBy: 1, // Move one slide at a time
    });
}

function sliderRotator() {
    var slider = tns({
        container: '.rep-testimonial-slider-main',
        items: 1,
        gutter: 0,
        mouseDrag: true,
        nav: true,
        navPosition: 'bottom',
        autoplay: autoplay,
        autoplayButtonOutput: false,
        slideBy: 1, // Move one slide at a time
    });
}