package jamsrpay

import (
	"context"
	"net/http"
)

type AssetsService struct {
	http *httpTransport
}

func (s *AssetsService) List(ctx context.Context, opts ...RequestOption) ([]Asset, error) {
	var out ListAssetsResponse
	if err := s.http.requestJSON(ctx, http.MethodGet, "/v1/assets", nil, false, false, &out, opts...); err != nil {
		return nil, err
	}
	return out.Assets, nil
}

func (s *AssetsService) Get(ctx context.Context, assetID AssetID, opts ...RequestOption) (*Asset, error) {
	id, err := requirePathParam(string(assetID), "assetID")
	if err != nil {
		return nil, err
	}
	var out Asset
	if err := s.http.requestJSON(ctx, http.MethodGet, "/v1/assets/"+id, nil, false, false, &out, opts...); err != nil {
		return nil, err
	}
	return &out, nil
}
