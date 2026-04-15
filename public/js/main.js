const API = "/wp-json/chat/v1/";



/* -------------------------- لاگین -------------------------- */



function loginUser() {

    let username = document.getElementById("username").value.trim();

    let password = document.getElementById("password").value.trim();

    let msgBox   = document.getElementById("login-msg");



    fetch(API + "login", {

        method: "POST",

        headers: { "Content-Type": "application/json" },

        body: JSON.stringify({ username, password })

    })

    .then(r => r.json())

    .then(res => {

        if (res.status === "success") {

            localStorage.setItem("token", res.token);

            localStorage.setItem("user_id", res.user_id);



            window.location.href = "chatroom.html";

        } else {

            msgBox.innerText = "نام کاربری یا رمز عبور اشتباه است";

        }

    });

}



/* ------------------------ دریافت پیام ------------------------ */



function loadMessages() {

    fetch(API + "messages")

    .then(r => r.json())

    .then(res => {

        let box = document.getElementById("messages");

        box.innerHTML = "";



        res.reverse().forEach(item => {

            box.innerHTML += `

                <div class="message">

                    <strong>کاربر ${item.user_id}</strong><br>

                    ${item.message}<br>

                    <small>${item.created_at}</small>

                </div>

            `;

        });



        box.scrollTop = box.scrollHeight;

    });

}



/* Long Polling هر 2 ثانیه */

if (window.location.href.includes("chatroom.html")) {

    loadMessages();

    setInterval(loadMessages, 2000);

}



/* ------------------------ ارسال پیام ------------------------ */



function sendMessage() {

    let msg = document.getElementById("msgInput").value.trim();

    let user_id = localStorage.getItem("user_id");



    if (!msg) return;



    fetch(API + "send", {

        method: "POST",

        headers: { "Content-Type": "application/json" },

        body: JSON.stringify({ user_id, message: msg })

    })

    .then(r => r.json())

    .then(res => {

        document.getElementById("msgInput").value = "";

        loadMessages();

    });

}

