package main

import (
	"encoding/json"
	"fmt"
	"log"
	"strconv"
	"time"

	"github.com/valyala/fasthttp"
)

type Response struct {
	Time           float64 `json:"time"`
	ID             string  `json:"id"`
	DelayRequested float64 `json:"delay_requested"`
}

func requestHandler(ctx *fasthttp.RequestCtx) {
	ctx.SetContentType("application/json")

	delayStr := string(ctx.QueryArgs().Peek("delay"))
	var delay float64
	if delayStr != "" {
		if d, err := strconv.ParseFloat(delayStr, 64); err == nil {
			delay = d
		}
	}

	if delay > 0 {
		duration := time.Duration(delay) * time.Millisecond
		time.Sleep(duration)
	}

	now := float64(time.Now().UnixNano()) / 1e9
	id := fmt.Sprintf("go_%d_%p", time.Now().UnixNano(), ctx)

	resp := Response{
		Time:           now,
		ID:             id,
		DelayRequested: delay,
	}

	jsonBytes, err := json.Marshal(resp)
	if err != nil {
		ctx.SetStatusCode(fasthttp.StatusInternalServerError)
		ctx.SetBodyString(`{"error":"json marshal failed"}`)
		return
	}

	ctx.SetBody(jsonBytes)
}

func main() {
	log.Println("Starting Go fasthttp server on :8081...")
	if err := fasthttp.ListenAndServe(":8081", requestHandler); err != nil {
		log.Fatalf("Error in ListenAndServe: %s", err)
	}
}
